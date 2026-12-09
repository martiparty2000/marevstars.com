import base64
import json
import logging
import secrets
from datetime import date, timedelta
from decimal import Decimal, InvalidOperation
from urllib import parse as urlparse, request as urlrequest

from django.conf import settings
from django.contrib import messages
from django.contrib.auth import login, logout, update_session_auth_hash
from django.contrib.auth.decorators import login_required, user_passes_test
from django.contrib.auth.hashers import make_password
from django.core.exceptions import ValidationError
from django.core.validators import validate_email
from django.db.models import BooleanField, Case, F, Value, When
from django.http import HttpResponse, JsonResponse
from django.shortcuts import get_object_or_404, redirect, render
from django.urls import reverse
from django.utils import timezone
from django.views.decorators.csrf import csrf_exempt
from django.views.decorators.http import require_POST

from .emails import (
    format_month_bg,
    resolve_base_url,
    send_2fa_email,
    send_monthly_reminder_email,
    send_payment_receipt_email,
    send_support_closed_email,
    send_support_staff_reply_email,
)
from .models import ApprovalLog, EmailOTP, MonthlyReminderLog, NewsPost, Player, PromoCode, SupportMessage, SupportTicket, TrainingPayment, UserProfile
from .reminders import dispatch_monthly_payment_reminders
from .sheets import google_sheets_configured, sync_members_to_sheet, sync_members_to_sheet_async

logger = logging.getLogger(__name__)

REMEMBER_ME_SECONDS = 60 * 60 * 24 * 30  # 30 days


MAX_NEWS_IMAGE_BYTES = 3 * 1024 * 1024  # 3 MB


def _extract_uploaded_image(uploaded_file, en=False):
    """Validate uploaded club news photo by magic bytes without requiring Pillow."""
    if not uploaded_file:
        return None, '', ''
    if getattr(uploaded_file, 'size', 0) > MAX_NEWS_IMAGE_BYTES:
        return None, '', (
            'Image file must be under 3 MB.' if en else 'Снимката трябва да е до 3 MB.'
        )
    raw = uploaded_file.read(MAX_NEWS_IMAGE_BYTES + 1)
    if len(raw) > MAX_NEWS_IMAGE_BYTES:
        return None, '', (
            'Image file must be under 3 MB.' if en else 'Снимката трябва да е до 3 MB.'
        )
    if raw.startswith(b'\x89PNG\r\n\x1a\n'):
        mime = 'image/png'
    elif raw.startswith(b'\xff\xd8\xff'):
        mime = 'image/jpeg'
    elif raw.startswith((b'GIF87a', b'GIF89a')):
        mime = 'image/gif'
    elif len(raw) >= 12 and raw[:4] == b'RIFF' and raw[8:12] == b'WEBP':
        mime = 'image/webp'
    else:
        return None, '', (
            'Upload a valid JPG, PNG, WebP, or GIF image.'
            if en else
            'Качете валидна снимка (JPG, PNG, WebP или GIF).'
        )
    return raw, mime, ''


def _turnstile_sitekey():
    sitekey = (getattr(settings, 'TURNSTILE_SITEKEY', '') or '').strip()
    secret = (getattr(settings, 'TURNSTILE_SECRET', '') or '').strip()
    return sitekey if (sitekey and secret) else ''


def _turnstile_expected_hostnames():
    configured = [
        h.strip().lower()
        for h in (getattr(settings, 'TURNSTILE_HOSTNAMES', None) or [])
        if h and h.strip()
    ]
    if configured:
        return set(configured) if settings.DEBUG else {h for h in configured if h not in {'localhost', '127.0.0.1'}}
    if settings.DEBUG:
        return {'localhost', '127.0.0.1'}
    return {
        h.strip().lower()
        for h in (getattr(settings, 'ALLOWED_HOSTS', None) or [])
        if h and h.strip() not in {'*', 'localhost', '127.0.0.1'}
    }


def _verify_turnstile(request, expected_action):
    """Canonical Cloudflare Turnstile server-side verification (fails closed)."""
    secret = (getattr(settings, 'TURNSTILE_SECRET', '') or '').strip()
    sitekey = (getattr(settings, 'TURNSTILE_SITEKEY', '') or '').strip()
    if not (sitekey and secret):
        return True

    token = (request.POST.get('cf-turnstile-response') or '').strip()
    expected_hostnames = _turnstile_expected_hostnames()
    if not isinstance(token, str) or not (0 < len(token) <= 2048) or not expected_hostnames:
        return False

    remote_ip = (
        request.META.get('HTTP_CF_CONNECTING_IP')
        or (request.META.get('HTTP_X_FORWARDED_FOR') or '').split(',')[0].strip()
        or request.META.get('REMOTE_ADDR', '')
    ).strip()
    payload = {'secret': secret, 'response': token}
    if remote_ip:
        payload['remoteip'] = remote_ip

    try:
        req = urlrequest.Request(
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            data=urlparse.urlencode(payload).encode('utf-8'),
            headers={'Content-Type': 'application/x-www-form-urlencoded'},
            method='POST',
        )
        with urlrequest.urlopen(req, timeout=10) as resp:
            if not (200 <= resp.status < 300):
                return False
            result = json.loads(resp.read().decode('utf-8', errors='replace') or '{}')
    except Exception as exc:
        logger.warning('Turnstile siteverify failed for action=%s: %s', expected_action, exc)
        return False

    return bool(
        result.get('success') is True
        and result.get('action') == expected_action
        and (result.get('hostname') or '').strip().lower() in expected_hostnames
    )


def _dashboard_redirect(request):
    base = reverse('team:staff_dashboard')
    tab = (request.POST.get('active_tab') or '').strip()
    if tab in {'payments', 'news', 'players', 'promos', 'support'}:
        url = f'{base}?tab={tab}'
        if tab == 'support':
            ssec = (request.POST.get('support_sec') or '').strip()
            if ssec in {'waiting', 'progress', 'archived'}:
                url = f'{url}&ssec={ssec}'
        return redirect(url)
    return redirect(base)


def is_owner_admin(user):
    return user.is_authenticated and (user.is_superuser or user.role in {'owner', 'head_coach', 'coach'})


def is_top_owner(user):
    return user.is_authenticated and (user.is_superuser or user.role == 'owner')


def is_exempt_from_fee(user):
    return user.is_authenticated and user.role in {'coach', 'head_coach'}


def _resolve_promo_code(raw_code, base_fee, en=False, user=None, exclude_order_id=''):
    code = (raw_code or '').strip().upper()
    if not code:
        return None, Decimal('0.00'), base_fee, ''
    promo = PromoCode.objects.filter(code__iexact=code).first()
    if not promo or not promo.is_valid_today():
        err = 'Invalid or expired promo code.' if en else 'Невалиден или изтекъл промо код.'
        return None, Decimal('0.00'), base_fee, err
    if user and promo.has_user_used(user=user, exclude_order_id=exclude_order_id):
        err = (
            'You have already used this promo code (1 use per profile).'
            if en else
            'Вече сте използвали този промо код (важи 1 път на профил).'
        )
        return None, Decimal('0.00'), base_fee, err
    discount, final_amount = promo.calculate_amounts(base_fee)
    return promo, discount, final_amount, ''


def _is_local_host(request):
    host = request.get_host().split(':')[0].lower()
    return host in {'127.0.0.1', 'localhost'}


def _mypos_configured():
    return all((
        settings.MYPOS_SID.strip(),
        settings.MYPOS_WALLET_NUMBER.strip(),
        settings.MYPOS_PRIVATE_KEY.strip(),
    ))


def _generate_unique_egn():
    for _ in range(20):
        candidate = 'MS' + secrets.token_hex(4).upper()
        if not UserProfile.objects.filter(egn=candidate).exists() and not UserProfile.objects.filter(username=candidate).exists():
            return candidate
    raise RuntimeError('Could not allocate unique user code.')


def _issue_otp(user, remember_me=True, purpose='login', target_email='', base_url=''):
    recipient = (target_email or user.email).strip()
    EmailOTP.objects.filter(user=user, purpose=purpose, is_used=False).update(is_used=True)
    code = f'{secrets.randbelow(1000000):06d}'
    otp = EmailOTP.objects.create(
        user=user,
        purpose=purpose,
        target_email=recipient,
        code=code,
        remember_me=remember_me,
        expires_at=timezone.now() + timedelta(minutes=10),
    )
    delivery = send_2fa_email(user, recipient, code, purpose=purpose, base_url=base_url)
    return otp, delivery


def _complete_login(request, user, remember_me=True):
    login(request, user, backend='django.contrib.auth.backends.ModelBackend')
    request.session.set_expiry(REMEMBER_ME_SECONDS)
    next_url = request.session.pop('post_login_next', '')
    if next_url:
        return redirect(next_url)
    if is_owner_admin(user):
        return redirect('team:staff_dashboard')
    return redirect('team:account')


def login_view(request):
    if request.user.is_authenticated:
        return redirect('team:staff_dashboard' if is_owner_admin(request.user) else 'team:account')

    error = ''
    identifier_value = ''
    en = request.session.get('site_language') == 'en'
    if request.method == 'POST':
        identifier_value = request.POST.get('email', '').strip()
        password = request.POST.get('password', '')
        remember_me = request.POST.get('remember_me', 'on') == 'on'
        next_url = request.POST.get('next', '').strip()
        if next_url.startswith('/'):
            request.session['post_login_next'] = next_url

        if not _verify_turnstile(request, 'login'):
            error = (
                'Please complete the bot verification check and try again.'
                if en else
                'Моля, потвърдете проверката „Не съм робот“ и опитайте отново.'
            )
            return render(request, 'login.html', {
                'error': error,
                'email_value': identifier_value,
                'next': request.GET.get('next', ''),
                'turnstile_sitekey': _turnstile_sitekey(),
            })

        user = None
        candidates = []
        if '@' in identifier_value:
            candidates = list(UserProfile.objects.filter(email__iexact=identifier_value).order_by('-is_superuser', 'pk'))
        elif identifier_value:
            candidates = list(UserProfile.objects.filter(egn__iexact=identifier_value).order_by('-is_superuser', 'pk'))

        for candidate in candidates:
            if candidate.is_active and candidate.check_password(password):
                user = candidate
                break

        if user:
            if not user.email_2fa_enabled:
                user.email_2fa_enabled = True
                user.save(update_fields=['email_2fa_enabled'])

            if user.email:
                otp, delivery = _issue_otp(
                    user,
                    remember_me=remember_me,
                    purpose='login',
                    target_email=user.email,
                    base_url=resolve_base_url(request),
                )
                request.session['pending_2fa_user_id'] = user.pk
                request.session['pending_2fa_otp_id'] = otp.pk
                if not delivery['sent'] and _is_local_host(request):
                    request.session['pending_2fa_dev_code'] = otp.code
                else:
                    request.session.pop('pending_2fa_dev_code', None)
                return redirect('team:verify_2fa')
            return _complete_login(request, user, remember_me)

        print(
            f'[auth] Login failed for {identifier_value!r} (candidates={len(candidates)}, active={[c.is_active for c in candidates]}).',
            flush=True,
        )
        error = (
            'Invalid email or password.'
            if request.session.get('site_language') == 'en'
            else 'Невалиден имейл или парола.'
        )

    return render(request, 'login.html', {
        'error': error,
        'email_value': identifier_value,
        'next': request.GET.get('next', ''),
        'turnstile_sitekey': _turnstile_sitekey(),
    })


def verify_2fa_view(request):
    user_id = request.session.get('pending_2fa_user_id')
    otp_id = request.session.get('pending_2fa_otp_id')
    if not user_id or not otp_id:
        return redirect('team:login')

    user = get_object_or_404(UserProfile, pk=user_id)
    otp = EmailOTP.objects.filter(pk=otp_id, user=user, purpose='login').first()
    error = ''
    en = request.session.get('site_language') == 'en'

    if request.method == 'POST':
        action = request.POST.get('action', 'verify')
        if action == 'resend':
            remember = otp.remember_me if otp else True
            otp, delivery = _issue_otp(
                user,
                remember_me=remember,
                purpose='login',
                target_email=user.email,
                base_url=resolve_base_url(request),
            )
            request.session['pending_2fa_otp_id'] = otp.pk
            if not delivery['sent'] and _is_local_host(request):
                request.session['pending_2fa_dev_code'] = otp.code
            else:
                request.session.pop('pending_2fa_dev_code', None)
            messages.success(request, 'A new verification code was sent.' if en else 'Изпратен е нов код за потвърждение.')
            return redirect('team:verify_2fa')

        entered = ''.join(request.POST.get('code', '').split())
        if not otp or not otp.is_valid():
            error = 'The code has expired. Request a new code.' if en else 'Кодът е изтекъл или невалиден. Заявете нов код.'
        elif secrets.compare_digest(entered, otp.code):
            otp.is_used = True
            otp.save(update_fields=['is_used'])
            remember_me = otp.remember_me
            for key in ('pending_2fa_user_id', 'pending_2fa_otp_id', 'pending_2fa_dev_code'):
                request.session.pop(key, None)
            return _complete_login(request, user, remember_me)
        else:
            otp.attempts += 1
            otp.save(update_fields=['attempts'])
            error = 'Incorrect verification code.' if en else 'Грешен код за потвърждение.'

    return render(request, 'login_verify.html', {
        'pending_email': user.email,
        'error': error,
        'dev_code': request.session.get('pending_2fa_dev_code') if _is_local_host(request) else '',
    })


def logout_view(request):
    logout(request)
    return redirect('team:home')


def forgot_password_view(request):
    if request.user.is_authenticated:
        return redirect('team:staff_dashboard' if is_owner_admin(request.user) else 'team:account')

    en = request.session.get('site_language') == 'en'
    error = ''
    email_value = ''
    if request.method == 'POST':
        email_value = request.POST.get('email', '').strip()
        try:
            validate_email(email_value)
        except ValidationError:
            error = 'Please enter a valid email address.' if en else 'Въведете валиден имейл адрес.'
        else:
            user = UserProfile.objects.filter(email__iexact=email_value, is_active=True).order_by('-is_superuser', 'pk').first()
            request.session['pending_reset_email'] = email_value
            if user:
                otp, delivery = _issue_otp(
                    user,
                    remember_me=True,
                    purpose='reset_password',
                    target_email=user.email,
                    base_url=resolve_base_url(request),
                )
                request.session['pending_reset_user_id'] = user.pk
                request.session['pending_reset_otp_id'] = otp.pk
                if not delivery['sent'] and _is_local_host(request):
                    request.session['pending_reset_dev_code'] = otp.code
                else:
                    request.session.pop('pending_reset_dev_code', None)
            else:
                for key in ('pending_reset_user_id', 'pending_reset_otp_id', 'pending_reset_dev_code'):
                    request.session.pop(key, None)
            return redirect('team:forgot_password_verify')

    return render(request, 'forgot_password.html', {
        'error': error,
        'email_value': email_value,
    })


def forgot_password_verify_view(request):
    email_label = request.session.get('pending_reset_email', '')
    if not email_label:
        return redirect('team:forgot_password')

    en = request.session.get('site_language') == 'en'
    error = ''
    user_id = request.session.get('pending_reset_user_id')
    otp_id = request.session.get('pending_reset_otp_id')
    user = UserProfile.objects.filter(pk=user_id, is_active=True).first() if user_id else None
    otp = EmailOTP.objects.filter(pk=otp_id, user=user, purpose='reset_password').first() if (user and otp_id) else None

    if request.method == 'POST':
        action = request.POST.get('action', 'verify')
        if action == 'resend':
            if user and user.email:
                otp, delivery = _issue_otp(
                    user,
                    remember_me=True,
                    purpose='reset_password',
                    target_email=user.email,
                    base_url=resolve_base_url(request),
                )
                request.session['pending_reset_otp_id'] = otp.pk
                if not delivery['sent'] and _is_local_host(request):
                    request.session['pending_reset_dev_code'] = otp.code
                else:
                    request.session.pop('pending_reset_dev_code', None)
            messages.success(
                request,
                'If the account exists, a new verification code has been sent.'
                if en else
                'Ако има профил с този имейл, беше изпратен нов 6-цифрен код.',
            )
            return redirect('team:forgot_password_verify')

        entered = ''.join(request.POST.get('code', '').split())
        new_pw = request.POST.get('new_password', '')
        confirm_pw = request.POST.get('confirm_password', '')

        if len(new_pw) < 8:
            error = 'New password must be at least 8 characters.' if en else 'Новата парола трябва да е поне 8 символа.'
        elif new_pw != confirm_pw:
            error = 'Passwords do not match.' if en else 'Двете пароли не съвпадат.'
        elif not otp or not otp.is_valid():
            error = 'Invalid or expired verification code.' if en else 'Кодът е невалиден или изтекъл.'
        elif secrets.compare_digest(entered, otp.code):
            otp.is_used = True
            otp.save(update_fields=['is_used'])
            user.set_password(new_pw)
            user.save(update_fields=['password'])
            for key in ('pending_reset_user_id', 'pending_reset_otp_id', 'pending_reset_email', 'pending_reset_dev_code'):
                request.session.pop(key, None)
            messages.success(
                request,
                'Your password has been updated. You can now log in.'
                if en else
                'Паролата е обновена успешно. Вече можете да влезете.',
            )
            return redirect('team:login')
        else:
            otp.attempts += 1
            otp.save(update_fields=['attempts'])
            error = 'Incorrect verification code.' if en else 'Грешен код за потвърждение.'

    return render(request, 'forgot_password_verify.html', {
        'pending_email': email_label,
        'error': error,
        'dev_code': request.session.get('pending_reset_dev_code') if _is_local_host(request) else '',
    })


@require_POST
def forgot_password_check_code(request):
    en = request.session.get('site_language') == 'en'
    code = ''.join((request.POST.get('code') or '').split())
    user_id = request.session.get('pending_reset_user_id')
    otp_id = request.session.get('pending_reset_otp_id')

    if len(code) != 6 or not user_id or not otp_id:
        return JsonResponse({
            'valid': False,
            'message': 'Invalid or expired code.' if en else 'Невалиден или изтекъл код.',
        })

    otp = EmailOTP.objects.filter(pk=otp_id, user_id=user_id, purpose='reset_password').first()
    if not otp or not otp.is_valid():
        return JsonResponse({
            'valid': False,
            'message': 'Code has expired or too many attempts.' if en else 'Кодът е изтекъл или твърде много опити.',
        })

    if secrets.compare_digest(code, otp.code):
        return JsonResponse({
            'valid': True,
            'message': 'Code confirmed - enter your new password.' if en else 'Кодът е потвърден - въведете новата парола.',
        })

    otp.attempts += 1
    otp.save(update_fields=['attempts'])
    return JsonResponse({
        'valid': False,
        'message': 'Incorrect code.' if en else 'Грешен код за потвърждение.',
    })


def _current_billing_month():
    return timezone.localdate().strftime('%Y-%m')


def _month_options():
    today = timezone.localdate()
    year, month = today.year, today.month
    bg_months = [
        '', 'Януари', 'Февруари', 'Март', 'Април', 'Май', 'Юни',
        'Юли', 'Август', 'Септември', 'Октомври', 'Ноември', 'Декември',
    ]
    en_months = [
        '', 'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ]
    options = []
    for offset in range(0, 3):
        m = month + offset
        y = year + (m - 1) // 12
        m = ((m - 1) % 12) + 1
        code = f'{y:04d}-{m:02d}'
        options.append({
            'code': code,
            'label_bg': f'{bg_months[m]} {y}',
            'label_en': f'{en_months[m]} {y}',
        })
    return options


@login_required
def account_view(request):
    en = request.session.get('site_language') == 'en'
    if request.method == 'POST':
        action = request.POST.get('action')
        if action == 'update_email':
            new_email = request.POST.get('email', '').strip()
            try:
                validate_email(new_email)
            except ValidationError:
                messages.error(request, 'Enter a valid email address.' if en else 'Въведете валиден имейл адрес.')
                return redirect('team:account')

            old_email = (request.user.email or '').strip()
            if old_email and new_email.lower() == old_email.lower():
                messages.info(request, 'That is already your current email.' if en else 'Това вече е текущият ви имейл адрес.')
                return redirect('team:account')

            exists = UserProfile.objects.filter(email__iexact=new_email).exclude(pk=request.user.pk).exists()
            if exists:
                messages.error(request, 'This email is already used by another account.' if en else 'Този имейл вече се използва от друг профил.')
                return redirect('team:account')

            if not old_email:
                request.user.email = new_email
                request.user.save(update_fields=['email'])
                sync_members_to_sheet_async()
                messages.success(request, 'Email updated successfully.' if en else 'Имейлът е обновен успешно.')
                return redirect('team:account')

            otp, delivery = _issue_otp(
                request.user,
                remember_me=True,
                purpose='change_email',
                target_email=old_email,
                base_url=resolve_base_url(request),
            )
            request.session['pending_account_action'] = {
                'type': 'change_email',
                'new_email': new_email,
                'old_email': old_email,
            }
            request.session['pending_account_otp_id'] = otp.pk
            if not delivery['sent'] and _is_local_host(request):
                request.session['pending_account_dev_code'] = otp.code
            else:
                request.session.pop('pending_account_dev_code', None)
            return redirect('team:account_verify')

        if action == 'change_password':
            current_pw = request.POST.get('current_password', '')
            new_pw = request.POST.get('new_password', '')
            confirm_pw = request.POST.get('confirm_password', '')
            if not request.user.check_password(current_pw):
                messages.error(request, 'Current password is incorrect.' if en else 'Текущата парола е грешна.')
                return redirect('team:account')
            if len(new_pw) < 8:
                messages.error(request, 'New password must be at least 8 characters.' if en else 'Новата парола трябва да е поне 8 символа.')
                return redirect('team:account')
            if new_pw != confirm_pw:
                messages.error(request, 'New passwords do not match.' if en else 'Новите пароли не съвпадат.')
                return redirect('team:account')

            target_email = (request.user.email or '').strip()
            if not target_email:
                messages.error(request, 'Set an email address first to use 2-step verification.' if en else 'Първо добавете имейл адрес за двуфакторно потвърждение.')
                return redirect('team:account')

            otp, delivery = _issue_otp(
                request.user,
                remember_me=True,
                purpose='change_password',
                target_email=target_email,
                base_url=resolve_base_url(request),
            )
            request.session['pending_account_action'] = {
                'type': 'change_password',
                'password_hash': make_password(new_pw),
            }
            request.session['pending_account_otp_id'] = otp.pk
            if not delivery['sent'] and _is_local_host(request):
                request.session['pending_account_dev_code'] = otp.code
            else:
                request.session.pop('pending_account_dev_code', None)
            return redirect('team:account_verify')

    current_month = _current_billing_month()
    payments = list(request.user.payments.all()[:12])
    paid_months = {p.billing_month for p in payments if p.status == 'paid'}
    month_options = _month_options()
    for opt in month_options:
        opt['is_paid'] = opt['code'] in paid_months

    return render(request, 'account.html', {
        'current_month': current_month,
        'current_month_paid': current_month in paid_months,
        'is_fee_exempt': is_exempt_from_fee(request.user),
        'monthly_fee': settings.MONTHLY_FEE_EUR,
        'month_options': month_options,
        'payments': payments,
        'mypos_ready': _mypos_configured(),
    })


@login_required
def account_verify_view(request):
    pending = request.session.get('pending_account_action')
    otp_id = request.session.get('pending_account_otp_id')
    if not pending or not otp_id:
        return redirect('team:account')

    purpose = pending.get('type')
    otp = EmailOTP.objects.filter(pk=otp_id, user=request.user, purpose=purpose).first()
    target_email = otp.target_email if otp else request.user.email
    error = ''
    en = request.session.get('site_language') == 'en'

    if request.method == 'POST':
        action = request.POST.get('action', 'verify')
        if action == 'cancel':
            for key in ('pending_account_action', 'pending_account_otp_id', 'pending_account_dev_code'):
                request.session.pop(key, None)
            messages.info(request, 'Verification cancelled.' if en else 'Промяната беше отменена.')
            return redirect('team:account')

        if action == 'resend':
            otp, delivery = _issue_otp(
                request.user,
                remember_me=True,
                purpose=purpose,
                target_email=target_email,
                base_url=resolve_base_url(request),
            )
            request.session['pending_account_otp_id'] = otp.pk
            if not delivery['sent'] and _is_local_host(request):
                request.session['pending_account_dev_code'] = otp.code
            else:
                request.session.pop('pending_account_dev_code', None)
            messages.success(request, 'A new verification code was sent.' if en else 'Изпратен е нов код за потвърждение.')
            return redirect('team:account_verify')

        entered = ''.join(request.POST.get('code', '').split())
        if not otp or not otp.is_valid():
            error = 'The code has expired. Request a new code.' if en else 'Кодът е изтекъл или невалиден. Заявете нов код.'
        elif secrets.compare_digest(entered, otp.code):
            otp.is_used = True
            otp.save(update_fields=['is_used'])
            if purpose == 'change_email':
                new_email = pending['new_email']
                if UserProfile.objects.filter(email__iexact=new_email).exclude(pk=request.user.pk).exists():
                    messages.error(request, 'This email is already used by another account.' if en else 'Този имейл вече се използва от друг профил.')
                else:
                    request.user.email = new_email
                    request.user.save(update_fields=['email'])
                    sync_members_to_sheet_async()
                    messages.success(request, 'Email updated successfully.' if en else 'Имейлът е сменен успешно и обновен в системата.')
            elif purpose == 'change_password':
                request.user.password = pending['password_hash']
                request.user.save(update_fields=['password'])
                update_session_auth_hash(request, request.user)
                messages.success(request, 'Password updated successfully.' if en else 'Паролата е сменена успешно.')

            for key in ('pending_account_action', 'pending_account_otp_id', 'pending_account_dev_code'):
                request.session.pop(key, None)
            return redirect('team:account')
        else:
            otp.attempts += 1
            otp.save(update_fields=['attempts'])
            error = 'Incorrect verification code.' if en else 'Грешен код за потвърждение.'

    return render(request, 'account_verify.html', {
        'purpose': purpose,
        'target_email': target_email,
        'pending': pending,
        'error': error,
        'dev_code': request.session.get('pending_account_dev_code') if _is_local_host(request) else '',
    })


@login_required
@require_POST
def checkout_start_view(request):
    en = request.session.get('site_language') == 'en'
    if is_exempt_from_fee(request.user):
        messages.info(request, 'Coaches do not pay monthly fees.' if en else 'Треньорите не дължат месечна такса.')
        return redirect('team:account')

    billing_month = request.POST.get('billing_month', _current_billing_month()).strip()
    valid_codes = {m['code'] for m in _month_options()}
    if billing_month not in valid_codes:
        billing_month = _current_billing_month()

    if TrainingPayment.objects.filter(user=request.user, billing_month=billing_month, status='paid').exists():
        messages.info(request, 'This month is already marked as paid.' if en else 'Този месец вече е платен.')
        return redirect('team:account')

    base_fee = Decimal(settings.MONTHLY_FEE_EUR).quantize(Decimal('0.01'))
    promo, discount_eur, final_amount, promo_err = _resolve_promo_code(
        request.POST.get('promo_code', ''),
        base_fee,
        en=en,
        user=request.user,
    )
    if promo_err:
        messages.error(request, promo_err)
        return redirect('team:account')

    order_id = f'MS-{billing_month.replace("-", "")}-{secrets.token_hex(3).upper()}'
    payment = TrainingPayment.objects.create(
        order_id=order_id,
        user=request.user,
        payer_name=request.user.full_name or '',
        payer_email=request.user.email or '',
        child_name=request.user.child_full_name or '',
        training_group=request.user.training_group or '',
        billing_month=billing_month,
        amount_eur=final_amount,
        promo_code=promo.code if promo else '',
        discount_eur=discount_eur,
        status='pending',
    )
    request.session['last_checkout_order_id'] = payment.order_id
    return redirect('team:checkout_order', order_id=payment.order_id)


def _sign_mypos_payload(fields_ordered):
    """Sign myPOS IPC form fields (base64(concatenated values) -> RSA-SHA256)."""
    from cryptography.hazmat.primitives import hashes, serialization
    from cryptography.hazmat.primitives.asymmetric import padding

    concat = '-'.join(str(val) for _, val in fields_ordered)
    concated_b64 = base64.b64encode(concat.encode('utf-8'))
    private_key = serialization.load_pem_private_key(
        settings.MYPOS_PRIVATE_KEY.encode('utf-8'),
        password=None,
    )
    signature = private_key.sign(concated_b64, padding.PKCS1v15(), hashes.SHA256())
    return base64.b64encode(signature).decode('ascii')


def _build_mypos_fields(request, payment):
    lang = 'EN' if request.session.get('site_language') == 'en' else 'BG'
    name_parts = (payment.user.full_name or 'Parent').split()
    first_name = name_parts[0]
    last_name = ' '.join(name_parts[1:]) or first_name
    amount_str = f'{payment.amount_eur:.2f}'
    fields = [
        ('IPCmethod', 'IPCPurchase'),
        ('IPCVersion', '1.4'),
        ('IPCLanguage', lang),
        ('SID', settings.MYPOS_SID),
        ('WalletNumber', settings.MYPOS_WALLET_NUMBER),
        ('KeyIndex', settings.MYPOS_KEY_INDEX),
        ('Amount', amount_str),
        ('Currency', 'EUR'),
        ('OrderID', payment.order_id),
        ('URL_OK', request.build_absolute_uri(reverse('team:checkout_success'))),
        ('URL_Cancel', request.build_absolute_uri(reverse('team:checkout_cancel'))),
        ('URL_Notify', request.build_absolute_uri(reverse('team:mypos_notify'))),
        ('CardTokenRequest', '0'),
        ('PaymentParametersRequired', '3'),
        ('CustomerEmail', payment.user.email or ''),
        ('CustomerFirstNames', first_name),
        ('CustomerFamilyName', last_name),
        ('Note', f'Marev Stars monthly fee {payment.billing_month}'),
        ('CartItems', '1'),
        ('Article_1', f'Monthly training {payment.billing_month}'),
        ('Quantity_1', '1'),
        ('Price_1', amount_str),
        ('Amount_1', amount_str),
        ('Currency_1', 'EUR'),
    ]
    signature = _sign_mypos_payload(fields)
    fields.append(('Signature', signature))
    return fields


@login_required
def checkout_order_view(request, order_id):
    payment = get_object_or_404(TrainingPayment, order_id=order_id)
    if payment.user_id != request.user.pk and not is_owner_admin(request.user):
        return redirect('team:account')

    en = request.session.get('site_language') == 'en'
    mypos_ready = _mypos_configured()
    request.session['last_checkout_order_id'] = payment.order_id
    base_fee = Decimal(settings.MONTHLY_FEE_EUR).quantize(Decimal('0.01'))

    already_paid = (
        payment.status == 'pending'
        and payment.user_id
        and TrainingPayment.objects.filter(
            user_id=payment.user_id,
            billing_month=payment.billing_month,
            status='paid',
        ).exclude(pk=payment.pk).exists()
    )
    if already_paid:
        payment.status = 'cancelled'
        payment.save(update_fields=['status'])
        messages.info(
            request,
            'This month has already been paid. Duplicate checkout cancelled.'
            if en else
            'Този месец вече е платен. Дублираната поръчка беше отменена автоматично.',
        )
        return redirect('team:account')

    if payment.status == 'pending' and payment.promo_code and not (
        request.method == 'POST' and request.POST.get('action') == 'apply_promo'
    ):
        attached = PromoCode.objects.filter(code__iexact=payment.promo_code).first()
        if not attached or not attached.is_valid_today() or attached.has_user_used(
            user=request.user,
            exclude_order_id=payment.order_id,
        ):
            payment.promo_code = ''
            payment.discount_eur = Decimal('0.00')
            payment.amount_eur = base_fee
            payment.save(update_fields=['promo_code', 'discount_eur', 'amount_eur'])
            messages.error(
                request,
                'This promo code can only be used once per profile and was removed.'
                if en else
                'Този промо код важи еднократно на профил и беше премахнат от поръчката.',
            )
            return redirect('team:checkout_order', order_id=payment.order_id)

    if request.method == 'POST':
        action = request.POST.get('action')
        if action == 'apply_promo' and payment.status == 'pending':
            raw_code = request.POST.get('promo_code', '')
            promo, discount_eur, final_amount, promo_err = _resolve_promo_code(
                raw_code,
                base_fee,
                en=en,
                user=request.user,
                exclude_order_id=payment.order_id,
            )
            if promo_err:
                messages.error(request, promo_err)
            elif promo:
                payment.promo_code = promo.code
                payment.discount_eur = discount_eur
                payment.amount_eur = final_amount
                payment.save(update_fields=['promo_code', 'discount_eur', 'amount_eur'])
                messages.success(
                    request,
                    f'Promo code {promo.code} applied (-{discount_eur:.2f} €).'
                    if en else
                    f'Промо кодът {promo.code} е приложен (-{discount_eur:.2f} €).',
                )
            else:
                payment.promo_code = ''
                payment.discount_eur = Decimal('0.00')
                payment.amount_eur = base_fee
                payment.save(update_fields=['promo_code', 'discount_eur', 'amount_eur'])
                messages.info(request, 'Promo code cleared.' if en else 'Промо кодът е премахнат.')
            return redirect('team:checkout_order', order_id=payment.order_id)

        if not mypos_ready or payment.amount_eur <= Decimal('0.00'):
            if action == 'simulate_paid' and payment.status == 'pending':
                if not _verify_turnstile(request, 'checkout'):
                    messages.error(
                        request,
                        'Please complete the bot verification check before continuing.'
                        if en else
                        'Моля, потвърдете проверката „Не съм робот“ преди да продължите.',
                    )
                    return redirect('team:checkout_order', order_id=payment.order_id)
                if request.POST.get('terms_presented') == '1' and request.POST.get('accept_terms') != 'on':
                    messages.error(
                        request,
                        'Please accept the Terms & Privacy Policy before paying.'
                        if en else
                        'Моля, приемете Общите условия и Политиката за поверителност преди плащане.',
                    )
                    return redirect('team:checkout_order', order_id=payment.order_id)
                payment.status = 'paid'
                payment.provider_ref = 'PROMO-100' if payment.amount_eur <= Decimal('0.00') else 'TEST-PREVIEW'
                payment.paid_at = timezone.now()
                payment.save(update_fields=['status', 'provider_ref', 'paid_at'])
                if payment.promo_code:
                    PromoCode.objects.filter(code=payment.promo_code).update(used_count=F('used_count') + 1)
                sync_members_to_sheet_async(payment.billing_month)
                receipt = send_payment_receipt_email(
                    payment,
                    base_url=resolve_base_url(request),
                    is_test=(payment.provider_ref == 'TEST-PREVIEW'),
                )
                if receipt.get('sent'):
                    messages.success(
                        request,
                        f'Payment recorded and receipt emailed to {payment.display_payer_email}.'
                        if en else
                        f'Плащането е успешно и разписката е изпратена на {payment.display_payer_email}.',
                    )
                else:
                    messages.success(
                        request,
                        'Payment recorded successfully.'
                        if en else
                        'Плащането за месечната такса е успешно отчетено.',
                    )
                return redirect(f"{reverse('team:checkout_receipt', args=[payment.order_id])}?paid=1")
            if action == 'cancel' and payment.status == 'pending':
                payment.status = 'cancelled'
                payment.save(update_fields=['status'])
                return redirect('team:account')

        elif action == 'confirm_mypos' and mypos_ready and payment.status == 'pending' and payment.amount_eur > Decimal('0.00'):
            if not _verify_turnstile(request, 'checkout'):
                messages.error(
                    request,
                    'Please complete the bot verification check before continuing.'
                    if en else
                    'Моля, потвърдете проверката „Не съм робот“ преди да продължите.',
                )
                return redirect('team:checkout_order', order_id=payment.order_id)
            if request.POST.get('accept_terms') != 'on':
                messages.error(
                    request,
                    'Please accept the Terms & Privacy Policy before paying.'
                    if en else
                    'Моля, приемете Общите условия и Политиката за поверителност преди плащане.',
                )
                return redirect('team:checkout_order', order_id=payment.order_id)
            return render(request, 'checkout.html', {
                'payment': payment,
                'base_fee': base_fee,
                'mypos_ready': True,
                'mypos_autosubmit': True,
                'mypos_url': settings.MYPOS_CHECKOUT_URL,
                'mypos_fields': _build_mypos_fields(request, payment),
                'turnstile_sitekey': _turnstile_sitekey(),
            })

    mypos_fields = (
        _build_mypos_fields(request, payment)
        if mypos_ready and payment.status == 'pending' and payment.amount_eur > Decimal('0.00')
        else []
    )
    return render(request, 'checkout.html', {
        'payment': payment,
        'base_fee': base_fee,
        'mypos_ready': mypos_ready,
        'mypos_autosubmit': False,
        'mypos_url': settings.MYPOS_CHECKOUT_URL,
        'mypos_fields': mypos_fields,
        'turnstile_sitekey': _turnstile_sitekey(),
    })


@login_required
def checkout_receipt_view(request, order_id):
    payment = get_object_or_404(TrainingPayment.objects.select_related('user'), order_id=order_id)
    if payment.user_id != request.user.pk and not is_owner_admin(request.user):
        return redirect('team:account')

    return render(request, 'receipt.html', {
        'payment': payment,
        'base_fee': Decimal(settings.MONTHLY_FEE_EUR).quantize(Decimal('0.01')),
        'month_label': format_month_bg(payment.billing_month),
        'is_test': payment.provider_ref == 'TEST-PREVIEW',
        'just_paid': request.GET.get('paid') == '1',
    })


@login_required
def checkout_success_view(request):
    en = request.session.get('site_language') == 'en'
    order_id = (
        request.GET.get('OrderID')
        or request.POST.get('OrderID')
        or request.session.pop('last_checkout_order_id', '')
    ).strip()
    if order_id:
        payment = TrainingPayment.objects.filter(order_id=order_id).first()
        if payment and (payment.user_id == request.user.pk or is_owner_admin(request.user)):
            return redirect(f"{reverse('team:checkout_receipt', args=[payment.order_id])}?paid=1")
    messages.success(
        request,
        'Payment completed! Your monthly status will update shortly.'
        if en else
        'Плащането беше прието! Статусът за месеца ще се обнови автоматично.',
    )
    return redirect('team:account')


@login_required
def checkout_cancel_view(request):
    en = request.session.get('site_language') == 'en'
    messages.info(request, 'Payment was cancelled.' if en else 'Плащането беше отказано.')
    return redirect('team:account')


@csrf_exempt
@require_POST
def mypos_notify_view(request):
    """Receive myPOS IPN callback when real myPOS Checkout is configured."""
    if not _mypos_configured() or not settings.MYPOS_PUBLIC_CERT.strip():
        return HttpResponse('NOT_CONFIGURED', status=400)

    order_id = request.POST.get('OrderID', '').strip()
    ipc_method = request.POST.get('IPCmethod', '').strip()
    signature_b64 = request.POST.get('Signature', '').strip()
    if not order_id or not signature_b64:
        return HttpResponse('INVALID', status=400)

    try:
        from cryptography import x509
        from cryptography.hazmat.primitives import hashes
        from cryptography.hazmat.primitives.asymmetric import padding

        ordered = [(k, v) for k, v in request.POST.items() if k != 'Signature']
        concat = '-'.join(str(v) for _, v in ordered)
        concated_b64 = base64.b64encode(concat.encode('utf-8'))
        cert = x509.load_pem_x509_certificate(settings.MYPOS_PUBLIC_CERT.encode('utf-8'))
        cert.public_key().verify(
            base64.b64decode(signature_b64),
            concated_b64,
            padding.PKCS1v15(),
            hashes.SHA256(),
        )
    except Exception as exc:
        logger.warning('Invalid myPOS signature for order %s: %s', order_id, exc)
        return HttpResponse('BAD_SIGNATURE', status=400)

    payment = TrainingPayment.objects.filter(order_id=order_id).first()
    if payment and ipc_method == 'IPCPurchaseNotify':
        was_paid = payment.status == 'paid'
        payment.status = 'paid'
        payment.provider_ref = request.POST.get('IPC_Trnref', '')[:120]
        payment.paid_at = timezone.now()
        payment.save(update_fields=['status', 'provider_ref', 'paid_at'])
        if not was_paid and payment.promo_code:
            PromoCode.objects.filter(code=payment.promo_code).update(used_count=F('used_count') + 1)
        sync_members_to_sheet_async(payment.billing_month)
        if not was_paid:
            send_payment_receipt_email(payment, base_url=resolve_base_url(request), is_test=False)
    return HttpResponse('OK')


@user_passes_test(is_owner_admin, login_url='team:login')
def admin_dashboard_view(request):
    en = request.session.get('site_language') == 'en'
    if request.method == 'POST':
        action = request.POST.get('action')
        if action == 'create_account':
            email = request.POST.get('email', '').strip()
            full_name = request.POST.get('full_name', '').strip()
            child_full_name = request.POST.get('child_full_name', '').strip()
            phone = request.POST.get('phone', '').strip()[:30]
            training_group = request.POST.get('training_group', '').strip()
            password = request.POST.get('password', '')
            role = request.POST.get('role', 'player')

            if role not in {'player', 'coach', 'head_coach'}:
                role = 'player'

            try:
                validate_email(email)
            except ValidationError:
                messages.error(request, 'Please enter a valid email address.' if en else 'Въведете валиден имейл адрес.')
                return redirect('team:staff_dashboard')

            if not full_name or len(password) < 8:
                messages.error(request, 'Full name and a password of at least 8 characters are required.' if en else 'Попълнете име и парола (поне 8 символа).')
            elif UserProfile.objects.filter(email__iexact=email).exists():
                messages.error(request, 'An account with this email already exists.' if en else 'Вече съществува профил с този имейл.')
            else:
                egn_code = _generate_unique_egn()
                new_user = UserProfile.objects.create_user(
                    egn=egn_code,
                    full_name=full_name,
                    email=email,
                    password=password,
                    role=role,
                    is_approved=True,
                    is_staff=(role in {'coach', 'head_coach'}),
                    child_full_name=child_full_name,
                    phone=phone,
                    training_group=training_group,
                    email_2fa_enabled=True,
                )
                ApprovalLog.objects.create(
                    actor=request.user,
                    target=new_user,
                    action='approve',
                    note=f'Created via Custom Admin Panel ({email})',
                )
                sync_members_to_sheet_async()
                messages.success(request, f'Account created for {full_name} ({email}).' if en else f'Създаден е профил за {full_name} ({email}).')
            return redirect('team:staff_dashboard')

        if action == 'delete_account':
            target = get_object_or_404(UserProfile, pk=request.POST.get('user_id'))
            if target.pk == request.user.pk:
                messages.error(request, 'You cannot delete your own active admin account.' if en else 'Не можете да изтриете собствения си админ профил.')
            elif is_top_owner(target) and not is_top_owner(request.user):
                messages.error(request, 'Only the club owner can remove this account.' if en else 'Само собственикът на клуба може да изтрие този профил.')
            else:
                for p in target.payments.all():
                    p.sync_user_snapshot()
                    p.save(update_fields=['payer_name', 'payer_email', 'child_name', 'training_group'])
                label = target.email or target.full_name
                target.delete()
                sync_members_to_sheet_async()
                messages.success(request, f'Deleted account {label}. Payment history is preserved.' if en else f'Профилът {label} е изтрит. Историята на плащанията е запазена.')
            return redirect('team:staff_dashboard')

        if action == 'edit_account':
            target = get_object_or_404(UserProfile, pk=request.POST.get('user_id'))
            if is_top_owner(target) and not is_top_owner(request.user):
                messages.error(request, 'Only the club owner can edit this account.' if en else 'Само собственикът на клуба може да редактира този профил.')
                return redirect('team:staff_dashboard')
            new_email = request.POST.get('new_email', '').strip()
            new_phone = request.POST.get('new_phone', '').strip()[:30]
            new_pw = request.POST.get('new_password', '')
            changed = []

            if new_email and new_email.lower() != (target.email or '').lower():
                try:
                    validate_email(new_email)
                except ValidationError:
                    messages.error(request, 'Please enter a valid email address.' if en else 'Въведете валиден имейл адрес.')
                    return redirect('team:staff_dashboard')
                if UserProfile.objects.filter(email__iexact=new_email).exclude(pk=target.pk).exists():
                    messages.error(request, 'This email is already used by another account.' if en else 'Този имейл вече се използва от друг профил.')
                    return redirect('team:staff_dashboard')
                target.email = new_email
                target.save(update_fields=['email'])
                changed.append('email' if en else 'имейл')

            if new_phone != (target.phone or ''):
                target.phone = new_phone
                target.save(update_fields=['phone'])
                changed.append('phone' if en else 'телефон')

            if new_pw:
                if len(new_pw) < 8:
                    messages.error(request, 'Password must be at least 8 characters.' if en else 'Новата парола трябва да е поне 8 символа.')
                    return redirect('team:staff_dashboard')
                target.set_password(new_pw)
                target.save(update_fields=['password'])
                if target.pk == request.user.pk:
                    update_session_auth_hash(request, target)
                changed.append('password' if en else 'парола')

            if changed:
                sync_members_to_sheet_async()
                summary = ' & '.join(changed)
                messages.success(
                    request,
                    f'Updated {summary} for {target.full_name} without 2FA.'
                    if en else
                    f'Обновени ({summary}) за {target.full_name} без 2FA.',
                )
            else:
                messages.info(request, 'No changes submitted.' if en else 'Няма въведени промени.')
            return redirect('team:staff_dashboard')

        if action == 'reset_password':
            target = get_object_or_404(UserProfile, pk=request.POST.get('user_id'))
            if is_top_owner(target) and not is_top_owner(request.user):
                messages.error(request, 'Only the club owner can edit this account.' if en else 'Само собственикът на клуба може да смени паролата на този профил.')
                return redirect('team:staff_dashboard')
            new_pw = request.POST.get('new_password', '')
            if len(new_pw) < 8:
                messages.error(request, 'Password must be at least 8 characters.' if en else 'Новата парола трябва да е поне 8 символа.')
            else:
                target.set_password(new_pw)
                target.save(update_fields=['password'])
                if target.pk == request.user.pk:
                    update_session_auth_hash(request, target)
                messages.success(request, f'Password updated for {target.email or target.full_name}.' if en else f'Паролата на {target.email or target.full_name} е сменена.')
            return redirect('team:staff_dashboard')

        if action == 'sync_sheet':
            res = sync_members_to_sheet()
            if res.get('synced'):
                messages.success(request, f"Google Sheet updated ({res.get('rows', 0)} rows)." if en else f"Google Sheet е синхронизиран ({res.get('rows', 0)} реда).")
            else:
                messages.error(request, res.get('reason', 'Google Sheet sync skipped.'))
            return redirect('team:staff_dashboard')

        if action == 'send_reminders':
            res = dispatch_monthly_payment_reminders(only_on_first=False, base_url=resolve_base_url(request))
            messages.success(
                request,
                f"Reminders ({res['month']}): sent {res['sent']}, failed {res['failed']}, already notified {res['already_reminded']}."
                if en else
                f"Напомняния ({res['month']}): изпратени {res['sent']}, неуспешни {res['failed']}, вече уведомени {res['already_reminded']}.",
            )
            return redirect('team:staff_dashboard')

        if action == 'test_reminder':
            res = send_monthly_reminder_email(
                request.user,
                _current_billing_month(),
                base_url=resolve_base_url(request),
            )
            if res.get('sent'):
                messages.success(
                    request,
                    f"Sample reminder email sent to {request.user.email}."
                    if en else
                    f"Тестово напомняне беше изпратено на {request.user.email}.",
                )
            else:
                messages.info(
                    request,
                    'Reminder preview generated in server logs (email provider is not configured locally).'
                    if en else
                    'Тестовото напомняне е генерирано в логовете (локално няма настроен имейл сървър).',
                )
            return redirect('team:staff_dashboard')

        if action == 'create_promo':
            code = ''.join(request.POST.get('code', '').split()).upper()[:32]
            discount_type = request.POST.get('discount_type', 'percent')
            if discount_type not in {'percent', 'fixed'}:
                discount_type = 'percent'
            raw_val = request.POST.get('discount_value', '').strip().replace(',', '.')
            raw_until = request.POST.get('valid_until', '').strip()
            try:
                val = Decimal(raw_val)
            except (InvalidOperation, ValueError):
                val = Decimal('0')

            valid_until = None
            if raw_until:
                try:
                    valid_until = date.fromisoformat(raw_until)
                except ValueError:
                    pass

            if not code or val <= Decimal('0'):
                messages.error(request, 'Enter a promo code and positive discount.' if en else 'Въведете промо код и валидна отстъпка.')
            elif discount_type == 'percent' and val > Decimal('100'):
                messages.error(request, 'Percentage discount cannot exceed 100%.' if en else 'Процентната отстъпка не може да надвишава 100%.')
            elif PromoCode.objects.filter(code__iexact=code).exists():
                messages.error(request, 'This promo code already exists.' if en else 'Този промо код вече съществува.')
            else:
                PromoCode.objects.create(
                    code=code,
                    discount_type=discount_type,
                    discount_value=val,
                    max_uses=None,
                    valid_until=valid_until,
                )
                messages.success(request, f'Promo code {code} created.' if en else f'Промо кодът {code} е създаден.')
            return _dashboard_redirect(request)

        if action == 'toggle_promo':
            promo = get_object_or_404(PromoCode, pk=request.POST.get('promo_id'))
            promo.is_active = not promo.is_active
            promo.save(update_fields=['is_active'])
            return _dashboard_redirect(request)

        if action == 'delete_promo':
            promo = get_object_or_404(PromoCode, pk=request.POST.get('promo_id'))
            code = promo.code
            promo.delete()
            messages.success(request, f'Promo code {code} deleted.' if en else f'Промо кодът {code} е изтрит.')
            return _dashboard_redirect(request)

        if action == 'create_news':
            title = (request.POST.get('title') or '').strip()[:180]
            category = (request.POST.get('category') or 'Школа').strip()
            valid_cats = {c[0] for c in NewsPost.CATEGORY_CHOICES}
            if category not in valid_cats:
                category = 'Школа'
            summary = (request.POST.get('summary') or '').strip()[:320]
            body = (request.POST.get('body') or '').strip()
            ext_url = (request.POST.get('external_image_url') or '').strip()
            is_published = request.POST.get('is_published') == 'on'
            img_bytes, img_mime, img_err = _extract_uploaded_image(request.FILES.get('image_file'), en=en)
            if not title or not body:
                messages.error(request, 'Enter a headline and article text.' if en else 'Въведете заглавие и текст на новината.')
            elif img_err:
                messages.error(request, img_err)
            else:
                NewsPost.objects.create(
                    title=title,
                    category=category,
                    summary=summary,
                    body=body,
                    image_bytes=img_bytes,
                    image_mime=img_mime,
                    external_image_url=ext_url,
                    is_published=is_published,
                    author=request.user,
                )
                messages.success(request, f'News "{title}" saved.' if en else f'Новината „{title}“ е запазена.')
            return _dashboard_redirect(request)

        if action == 'edit_news':
            post = get_object_or_404(NewsPost, pk=request.POST.get('news_id'))
            title = (request.POST.get('title') or '').strip()[:180]
            category = (request.POST.get('category') or post.category).strip()
            valid_cats = {c[0] for c in NewsPost.CATEGORY_CHOICES}
            if category not in valid_cats:
                category = post.category
            summary = (request.POST.get('summary') or '').strip()[:320]
            body = (request.POST.get('body') or '').strip()
            ext_url = (request.POST.get('external_image_url') or '').strip()
            img_bytes, img_mime, img_err = _extract_uploaded_image(request.FILES.get('image_file'), en=en)
            if not title or not body:
                messages.error(request, 'Enter a headline and article text.' if en else 'Заглавието и текстът са задължителни.')
            elif img_err:
                messages.error(request, img_err)
            else:
                post.title = title
                post.category = category
                post.summary = summary
                post.body = body
                post.external_image_url = ext_url
                if img_bytes is not None:
                    post.image_bytes = img_bytes
                    post.image_mime = img_mime
                elif request.POST.get('clear_image') == 'on':
                    post.image_bytes = None
                    post.image_mime = ''
                post.save()
                messages.success(request, 'News article updated.' if en else 'Новината е обновена.')
            return _dashboard_redirect(request)

        if action == 'toggle_news':
            post = get_object_or_404(NewsPost, pk=request.POST.get('news_id'))
            post.is_published = not post.is_published
            post.save(update_fields=['is_published'])
            return _dashboard_redirect(request)

        if action == 'delete_news':
            post = get_object_or_404(NewsPost, pk=request.POST.get('news_id'))
            title = post.title
            post.delete()
            messages.success(request, f'News "{title}" deleted.' if en else f'Новината „{title}“ е изтрита.')
            return _dashboard_redirect(request)

        if action == 'create_player':
            full_name = (request.POST.get('full_name') or '').strip()[:120]
            raw_num = (request.POST.get('jersey_number') or '').strip()
            jersey_num = None
            if raw_num.isdigit():
                val = int(raw_num)
                if 0 <= val <= 999:
                    jersey_num = val
            position = (request.POST.get('position') or 'Полузащитник').strip()
            if position not in {c[0] for c in Player.POSITION_CHOICES}:
                position = 'Полузащитник'
            age_group = (request.POST.get('age_group') or '7-12').strip()
            if age_group not in {c[0] for c in Player.GROUP_CHOICES}:
                age_group = '7-12'
            bio = (request.POST.get('bio') or '').strip()[:240]
            ext_url = (request.POST.get('external_image_url') or '').strip()
            is_active = request.POST.get('is_active') == 'on'
            img_bytes, img_mime, img_err = _extract_uploaded_image(request.FILES.get('photo_file'), en=en)
            if not full_name:
                messages.error(request, 'Enter player name.' if en else 'Въведете име на играча.')
            elif img_err:
                messages.error(request, img_err)
            else:
                Player.objects.create(
                    full_name=full_name,
                    jersey_number=jersey_num,
                    position=position,
                    age_group=age_group,
                    bio=bio,
                    photo_bytes=img_bytes,
                    photo_mime=img_mime,
                    external_image_url=ext_url,
                    is_active=is_active,
                )
                messages.success(request, f'Player "{full_name}" added.' if en else f'Играчът „{full_name}“ е добавен.')
            return _dashboard_redirect(request)

        if action == 'edit_player':
            player = get_object_or_404(Player, pk=request.POST.get('player_id'))
            full_name = (request.POST.get('full_name') or '').strip()[:120]
            raw_num = (request.POST.get('jersey_number') or '').strip()
            jersey_num = None
            if raw_num.isdigit():
                val = int(raw_num)
                if 0 <= val <= 999:
                    jersey_num = val
            position = (request.POST.get('position') or player.position).strip()
            if position not in {c[0] for c in Player.POSITION_CHOICES}:
                position = player.position
            age_group = (request.POST.get('age_group') or player.age_group).strip()
            if age_group not in {c[0] for c in Player.GROUP_CHOICES}:
                age_group = player.age_group
            bio = (request.POST.get('bio') or '').strip()[:240]
            ext_url = (request.POST.get('external_image_url') or '').strip()
            img_bytes, img_mime, img_err = _extract_uploaded_image(request.FILES.get('photo_file'), en=en)
            if not full_name:
                messages.error(request, 'Player name is required.' if en else 'Името на играча е задължително.')
            elif img_err:
                messages.error(request, img_err)
            else:
                player.full_name = full_name
                player.jersey_number = jersey_num
                player.position = position
                player.age_group = age_group
                player.bio = bio
                player.external_image_url = ext_url
                if img_bytes is not None:
                    player.photo_bytes = img_bytes
                    player.photo_mime = img_mime
                elif request.POST.get('clear_image') == 'on':
                    player.photo_bytes = None
                    player.photo_mime = ''
                player.save()
                messages.success(request, 'Player updated.' if en else 'Профилът на играча е обновен.')
            return _dashboard_redirect(request)

        if action == 'toggle_player':
            player = get_object_or_404(Player, pk=request.POST.get('player_id'))
            player.is_active = not player.is_active
            player.save(update_fields=['is_active'])
            return _dashboard_redirect(request)

        if action == 'delete_player':
            player = get_object_or_404(Player, pk=request.POST.get('player_id'))
            name = player.full_name
            player.delete()
            messages.success(request, f'Player "{name}" removed.' if en else f'Играчът „{name}“ е премахнат.')
            return _dashboard_redirect(request)

        if action == 'support_reply':
            ticket = get_object_or_404(SupportTicket, pk=request.POST.get('ticket_id'))
            reply_text = (request.POST.get('reply_text') or '').strip()[:2000]
            mark_done = request.POST.get('mark_done') == '1'
            if ticket.status == 'archived':
                messages.info(request, 'This ticket is already closed.' if en else 'Този билет вече е приключен (Изпълнен).')
                return _dashboard_redirect(request)
            if not reply_text and not mark_done:
                messages.error(request, 'Enter a reply message.' if en else 'Напишете текст на отговора.')
                return _dashboard_redirect(request)
            if reply_text:
                SupportMessage.objects.create(
                    ticket=ticket,
                    author_type='staff',
                    author=request.user,
                    text=reply_text,
                )
                ticket.status = 'archived' if mark_done else 'handled'
                ticket.save(update_fields=['status', 'updated_at'])
                email_res = send_support_staff_reply_email(
                    ticket,
                    reply_text,
                    staff_name=request.user.full_name,
                    base_url=resolve_base_url(request),
                )
                if mark_done:
                    SupportMessage.objects.create(
                        ticket=ticket,
                        author_type='bot',
                        text='Билетът е маркиран като Изпълнен и е затворен.',
                    )
                    send_support_closed_email(ticket, staff_name=request.user.full_name, base_url=resolve_base_url(request))
                    messages.success(
                        request,
                        f'Reply emailed to {ticket.sender_email} and ticket #{ticket.pk} closed.'
                        if en else
                        f'Отговорът е изпратен на {ticket.sender_email or "подателя"} и билет #{ticket.pk} е затворен (Изпълнен).',
                    )
                elif email_res.get('sent'):
                    messages.success(
                        request,
                        f'Reply emailed from support@marevstars.com to {ticket.sender_email}.'
                        if en else
                        f'Отговорът е изпратен по имейл до {ticket.sender_email}.',
                    )
                else:
                    messages.success(request, f'Reply saved on ticket #{ticket.pk}.' if en else f'Отговорът по билет #{ticket.pk} е записан.')
            elif mark_done:
                ticket.status = 'archived'
                ticket.save(update_fields=['status', 'updated_at'])
                SupportMessage.objects.create(
                    ticket=ticket,
                    author_type='bot',
                    text='Билетът е маркиран като Изпълнен и е затворен.',
                )
                send_support_closed_email(ticket, staff_name=request.user.full_name, base_url=resolve_base_url(request))
                messages.success(
                    request,
                    f'Ticket #{ticket.pk} marked Done and auto-closed email sent.'
                    if en else
                    f'Билет #{ticket.pk} е маркиран като Изпълнен и е изпратен автоматичен имейл за затваряне.',
                )
            return _dashboard_redirect(request)

        if action == 'support_close':
            ticket = get_object_or_404(SupportTicket, pk=request.POST.get('ticket_id'))
            if ticket.status != 'archived':
                ticket.status = 'archived'
                ticket.save(update_fields=['status', 'updated_at'])
                SupportMessage.objects.create(
                    ticket=ticket,
                    author_type='bot',
                    text='Билетът е маркиран като Изпълнен и е затворен.',
                )
                send_support_closed_email(ticket, staff_name=request.user.full_name, base_url=resolve_base_url(request))
                messages.success(
                    request,
                    f'Ticket #{ticket.pk} marked Done and closure email sent.'
                    if en else
                    f'Билет #{ticket.pk} е маркиран като Изпълнен и е изпратен автоматичен имейл за затваряне.',
                )
            return _dashboard_redirect(request)

        if action == 'support_delete':
            ticket = get_object_or_404(SupportTicket, pk=request.POST.get('ticket_id'))
            tid = ticket.pk
            ticket.delete()
            messages.success(request, f'Ticket #{tid} deleted.' if en else f'Билет #{tid} е изтрит.')
            return _dashboard_redirect(request)

    current_month = _current_billing_month()
    paid_user_ids = set(
        TrainingPayment.objects.filter(billing_month=current_month, status='paid')
        .values_list('user_id', flat=True)
    )
    viewer_is_top_owner = is_top_owner(request.user)
    accounts = list(UserProfile.objects.order_by('-date_joined'))
    for acc in accounts:
        acc.paid_this_month = acc.pk in paid_user_ids
        acc.can_manage = viewer_is_top_owner or not is_top_owner(acc)

    recent_payments = list(TrainingPayment.objects.select_related('user')[:30])
    total_collected = sum(
        TrainingPayment.objects.filter(status='paid').values_list('amount_eur', flat=True),
        Decimal('0.00'),
    )
    reminded_count = MonthlyReminderLog.objects.filter(billing_month=current_month).count()
    promo_codes = list(PromoCode.objects.all()[:25])
    news_posts = list(
        NewsPost.objects.select_related('author')
        .defer('image_bytes')
        .annotate(
            has_uploaded_image=Case(
                When(image_bytes__isnull=False, then=Value(True)),
                default=Value(False),
                output_field=BooleanField(),
            )
        )[:40]
    )
    players_list = list(
        Player.objects.defer('photo_bytes').annotate(
            has_uploaded_image=Case(
                When(photo_bytes__isnull=False, then=Value(True)),
                default=Value(False),
                output_field=BooleanField(),
            )
        )[:80]
    )
    en_ui = getattr(request, 'LANGUAGE_CODE', '') == 'en'
    support_tickets = list(SupportTicket.objects.prefetch_related('messages')[:100])
    support_waiting = [t for t in support_tickets if t.status == 'active']
    support_in_progress = [t for t in support_tickets if t.status == 'handled']
    support_archived = [t for t in support_tickets if t.status == 'archived']
    support_sections = [
        {
            'key': 'waiting',
            'label': 'Waiting Answer' if en_ui else 'Чака отговор',
            'count': len(support_waiting),
            'items': support_waiting,
            'empty': (
                'No emails waiting for an answer right now.'
                if en_ui else
                'Няма имейли, които чакат отговор.'
            ),
        },
        {
            'key': 'progress',
            'label': 'In Progress' if en_ui else 'В процес',
            'count': len(support_in_progress),
            'items': support_in_progress,
            'empty': (
                'No tickets currently in progress.'
                if en_ui else
                'Няма активни запитвания в процес.'
            ),
        },
        {
            'key': 'archived',
            'label': 'Archived' if en_ui else 'Архивирани',
            'count': len(support_archived),
            'items': support_archived,
            'empty': (
                'No archived (done) tickets yet.'
                if en_ui else
                'Все още няма архивирани (изпълнени) билети.'
            ),
        },
    ]
    active_support_sec = (request.GET.get('ssec') or '').strip()
    if active_support_sec not in {'waiting', 'progress', 'archived'}:
        active_support_sec = 'waiting' if (support_waiting or not support_in_progress) else 'progress'
    support_open_count = len(support_waiting) + len(support_in_progress)
    active_tab = (request.GET.get('tab') or 'profiles').strip()
    if active_tab not in {'profiles', 'payments', 'news', 'players', 'promos', 'support'}:
        active_tab = 'profiles'

    return render(request, 'dashboard.html', {
        'accounts': accounts,
        'account_count': len(accounts),
        'paid_count': len(paid_user_ids),
        'reminded_count': reminded_count,
        'current_month': current_month,
        'current_month_label': format_month_bg(current_month),
        'recent_payments': recent_payments,
        'promo_codes': promo_codes,
        'news_posts': news_posts,
        'players_list': players_list,
        'player_positions': [p[0] for p in Player.POSITION_CHOICES],
        'player_groups': Player.GROUP_CHOICES,
        'support_tickets': support_tickets,
        'support_sections': support_sections,
        'active_support_sec': active_support_sec,
        'support_open_count': support_open_count,
        'news_categories': [c[0] for c in NewsPost.CATEGORY_CHOICES],
        'active_tab': active_tab,
        'total_collected': total_collected,
        'is_top_owner': is_top_owner(request.user),
        'mypos_ready': _mypos_configured(),
        'sheets_ready': google_sheets_configured(),
        'google_sheet_url': f'https://docs.google.com/spreadsheets/d/{settings.GOOGLE_SHEET_ID}/edit',
        'pending_count': UserProfile.objects.filter(is_approved=False).count(),
    })
