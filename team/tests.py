from datetime import date
from decimal import Decimal
from io import BytesIO
from unittest.mock import patch
from urllib import error as urlerror

from django.core import mail
from django.core.files.uploadedfile import SimpleUploadedFile
from django.test import TestCase, override_settings
from django.urls import reverse

from .models import EmailOTP, MonthlyReminderLog, NewsPost, Player, PromoCode, TrainingPayment, UserProfile
from .reminders import dispatch_monthly_payment_reminders
from .sheets import build_sheet_rows, sync_members_to_sheet


class PublicAuthAndPaymentRemovalTests(TestCase):
    def test_public_register_route_remains_removed(self):
        with self.assertRaisesMessage(Exception, 'Reverse for'):
            reverse('team:register')
        self.assertEqual(self.client.get('/register/').status_code, 404)


class PublicPagesTests(TestCase):
    def test_all_public_pages_render_in_bg_and_en(self):
        routes = [
            'team:home',
            'team:schedule',
            'team:players',
            'team:coaches',
            'team:news',
            'team:contact',
            'team:terms',
            'team:privacy',
            'team:cookies',
            'team:login',
        ]
        for lang in ('bg', 'en'):
            for route in routes:
                response = self.client.get(reverse(route), {'lang': lang})
                self.assertEqual(response.status_code, 200, f'{route} ({lang}) failed')

        coaches_bg = self.client.get(reverse('team:coaches'), {'lang': 'bg'})
        self.assertNotContains(coaches_bg, 'Без кол центрове')
        self.assertNotContains(coaches_bg, 'на секундата')
        contact_bg = self.client.get(reverse('team:contact'), {'lang': 'bg'})
        self.assertNotContains(contact_bg, 'в момента е на терена с децата')
        self.assertContains(contact_bg, '7-12')
        self.assertContains(contact_bg, 'засега в брой')

    def test_header_has_login_only_without_register(self):
        response = self.client.get(reverse('team:home'), {'lang': 'bg'})
        self.assertContains(response, reverse('team:login'))
        self.assertNotContains(response, '/register/')
        self.assertContains(response, 'band-matches')
        self.assertContains(response, 'band-cta-pitch')
        self.assertContains(response, reverse('team:fixtures'))
        self.assertContains(response, '0 : 2')
        fixtures_page = self.client.get(reverse('team:fixtures'), {'lang': 'bg'})
        self.assertContains(fixtures_page, '1 : 0')
        self.assertContains(fixtures_page, 'Отложен')


class PortalAuthAdminAndCheckoutTests(TestCase):
    def setUp(self):
        self.owner = UserProfile.objects.create_superuser(
            egn='OWNER00001',
            full_name='Martin Dimitrov',
            email='martin.dimitrov1020@gmail.com',
            password='OwnerPassword123!',
            email_2fa_enabled=True,
        )

    def test_always_on_2fa_login_email_password_and_google_sheet_rows(self):
        # Owner login -> 2FA required (always stays signed in 30 days even if checkbox omitted)
        resp = self.client.post(reverse('team:login'), {
            'email': 'martin.dimitrov1020@gmail.com',
            'password': 'OwnerPassword123!',
        })
        self.assertRedirects(resp, reverse('team:verify_2fa'))
        otp = EmailOTP.objects.get(user=self.owner, purpose='login', is_used=False)
        self.assertEqual(otp.target_email, 'martin.dimitrov1020@gmail.com')

        ok = self.client.post(reverse('team:verify_2fa'), {'action': 'verify', 'code': otp.code})
        self.assertRedirects(ok, reverse('team:staff_dashboard'))
        self.assertGreater(self.client.session.get_expiry_age(), 60 * 60 * 24 * 20)
        self.assertFalse(self.client.session.get_expire_at_browser_close())

        # Create parent account from Custom Admin Panel (with phone)
        create = self.client.post(reverse('team:staff_dashboard'), {
            'action': 'create_account',
            'email': 'old.parent@example.com',
            'full_name': 'Иван Георгиев',
            'child_full_name': 'Борис Георгиев',
            'phone': '0888123456',
            'training_group': '7-12',
            'role': 'player',
            'password': 'TempParent123!',
        })
        self.assertRedirects(create, reverse('team:staff_dashboard'))
        parent = UserProfile.objects.get(email='old.parent@example.com')
        self.assertTrue(parent.email_2fa_enabled)

        # Parent login ALWAYS triggers 2FA as well
        self.client.logout()
        p_login = self.client.post(reverse('team:login'), {
            'email': 'old.parent@example.com',
            'password': 'TempParent123!',
            'remember_me': 'on',
        })
        self.assertRedirects(p_login, reverse('team:verify_2fa'))
        p_otp = EmailOTP.objects.get(user=parent, purpose='login', is_used=False)
        self.assertRedirects(
            self.client.post(reverse('team:verify_2fa'), {'action': 'verify', 'code': p_otp.code}),
            reverse('team:account'),
        )

        # No disable-2FA button on account page
        acc_page = self.client.get(reverse('team:account'))
        self.assertContains(acc_page, '2FA: Винаги активна')
        self.assertNotContains(acc_page, 'toggle_2fa')

        # Change Email -> requires 2FA sent specifically to the OLD email
        email_req = self.client.post(reverse('team:account'), {
            'action': 'update_email',
            'email': 'new.parent@example.com',
        })
        self.assertRedirects(email_req, reverse('team:account_verify'))
        email_otp = EmailOTP.objects.get(user=parent, purpose='change_email', is_used=False)
        self.assertEqual(email_otp.target_email, 'old.parent@example.com')

        # Before verifying OTP, email must NOT have changed
        parent.refresh_from_db()
        self.assertEqual(parent.email, 'old.parent@example.com')

        # Verify OTP -> email updates
        self.assertRedirects(
            self.client.post(reverse('team:account_verify'), {'action': 'verify', 'code': email_otp.code}),
            reverse('team:account'),
        )
        parent.refresh_from_db()
        self.assertEqual(parent.email, 'new.parent@example.com')

        # Change Password -> requires 2FA
        pw_req = self.client.post(reverse('team:account'), {
            'action': 'change_password',
            'current_password': 'TempParent123!',
            'new_password': 'NewParentPass456!',
            'confirm_password': 'NewParentPass456!',
        })
        self.assertRedirects(pw_req, reverse('team:account_verify'))
        pw_otp = EmailOTP.objects.get(user=parent, purpose='change_password', is_used=False)
        self.assertEqual(pw_otp.target_email, 'new.parent@example.com')
        parent.refresh_from_db()
        self.assertTrue(parent.check_password('TempParent123!'))

        self.assertRedirects(
            self.client.post(reverse('team:account_verify'), {'action': 'verify', 'code': pw_otp.code}),
            reverse('team:account'),
        )
        parent.refresh_from_db()
        self.assertTrue(parent.check_password('NewParentPass456!'))

        # Google Sheet row before paying shows phone, 65.00 due, Неплатено & Bulgarian month
        _, unpaid_rows, unpaid_summary = build_sheet_rows('2026-12')
        self.assertEqual(unpaid_rows[0][0], 'Борис Георгиев')
        self.assertEqual(unpaid_rows[0][1], 'Иван Георгиев')
        self.assertEqual(unpaid_rows[0][2], '0888123456')
        self.assertEqual(unpaid_rows[0][5], '65.00')
        self.assertEqual(unpaid_rows[0][6], 'Неплатено')
        self.assertEqual(unpaid_rows[0][7], 'Декември 2026')
        self.assertEqual(unpaid_rows[0][11], '0.00')
        self.assertEqual(unpaid_summary[1][1], '=COUNTA(A2:A500)')
        self.assertEqual(unpaid_summary[4][1], '=SUM(L2:L500)')
        self.assertEqual(unpaid_summary[5][1], '=SUM(F2:F500)')

        # Checkout -> Simulate payment -> redirects to celebratory receipt & updates Google Sheet
        self.client.post(reverse('team:checkout_start'), {'billing_month': '2026-12'})
        payment = TrainingPayment.objects.get(user=parent, billing_month='2026-12')
        self.assertEqual(payment.amount_eur, Decimal('65.00'))
        paid_resp = self.client.post(reverse('team:checkout_order', args=[payment.order_id]), {'action': 'simulate_paid'})
        self.assertRedirects(paid_resp, f"{reverse('team:checkout_receipt', args=[payment.order_id])}?paid=1")

        _, paid_rows, paid_summary = build_sheet_rows('2026-12')
        self.assertEqual(paid_rows[0][5], '0.00')
        self.assertEqual(paid_rows[0][6], 'Платено')
        self.assertEqual(paid_rows[0][9], payment.order_id)
        self.assertTrue(paid_rows[0][10].endswith(f'/checkout/{payment.order_id}/receipt/'))
        self.assertNotIn('=HYPERLINK', paid_rows[0][10])
        self.assertEqual(paid_rows[0][11], '65.00')
        self.assertEqual(paid_summary[4][1], '=SUM(L2:L500)')

        # Admin panel sees updated email, can edit email & password without 2FA, and can delete parent
        self.client.logout()
        self.client.force_login(self.owner)
        dash = self.client.get(reverse('team:staff_dashboard'))
        self.assertContains(dash, 'new.parent@example.com')
        self.assertContains(dash, payment.order_id)

        edit_resp = self.client.post(reverse('team:staff_dashboard'), {
            'action': 'edit_account',
            'user_id': parent.pk,
            'new_email': 'admin.edited@example.com',
            'new_password': 'AdminResetPass789!',
        })
        self.assertRedirects(edit_resp, reverse('team:staff_dashboard'))
        parent.refresh_from_db()
        self.assertEqual(parent.email, 'admin.edited@example.com')
        self.assertTrue(parent.check_password('AdminResetPass789!'))

        self.client.post(reverse('team:staff_dashboard'), {'action': 'delete_account', 'user_id': parent.pk})
        self.assertFalse(UserProfile.objects.filter(pk=parent.pk).exists())


class InitialAdminBootstrapTests(TestCase):
    def test_bootstrap_handles_empty_initial_admin_egn(self):
        import os
        from unittest.mock import patch
        from .middleware import EnsureDatabaseReadyMiddleware

        EnsureDatabaseReadyMiddleware._admin_bootstrapped = False
        with patch.dict(os.environ, {
            'INITIAL_ADMIN_EGN': '',
            'INITIAL_ADMIN_EMAIL': 'boot@example.com',
            'INITIAL_ADMIN_PASSWORD': 'BootPassword123!',
        }):
            mw = EnsureDatabaseReadyMiddleware(lambda r: None)
            mw.ensure_initial_support_admin()

        created = UserProfile.objects.get(email='boot@example.com')
        self.assertTrue(created.is_superuser)
        self.assertTrue(created.check_password('BootPassword123!'))
        self.assertTrue(created.email_2fa_enabled)

        # Updating INITIAL_ADMIN_PASSWORD syncs an existing owner account automatically
        EnsureDatabaseReadyMiddleware._admin_bootstrapped = False
        with patch.dict(os.environ, {
            'INITIAL_ADMIN_EGN': '',
            'INITIAL_ADMIN_EMAIL': 'boot@example.com',
            'INITIAL_ADMIN_PASSWORD': 'UpdatedBootPassword456!',
        }):
            EnsureDatabaseReadyMiddleware(lambda r: None).ensure_initial_support_admin()

        created.refresh_from_db()
        self.assertTrue(created.check_password('UpdatedBootPassword456!'))
        EnsureDatabaseReadyMiddleware._admin_bootstrapped = False


@override_settings(EMAIL_BACKEND='django.core.mail.backends.locmem.EmailBackend', BREVO_API_KEY='')
class StyledEmailsReceiptsAndMonthlyReminderTests(TestCase):
    def test_2fa_and_test_checkout_send_branded_html_emails_and_toggles_render(self):
        admin = UserProfile.objects.create_superuser(
            egn='OWNER00001',
            full_name='Martin Dimitrov',
            email='owner@example.com',
            password='OwnerPassword123!',
            email_2fa_enabled=True,
        )
        parent = UserProfile.objects.create_user(
            egn='MSPAR0001',
            full_name='Иван Петров',
            child_full_name='Георги Петров',
            email='parent@example.com',
            password='ParentPassword123!',
            role='player',
            training_group='7-12',
            is_approved=True,
            email_2fa_enabled=True,
        )

        # Login page has password show/hide toggle
        login_page = self.client.get(reverse('team:login'))
        self.assertContains(login_page, 'data-toggle-password="id_password"')

        # Login sends styled 2FA email containing club logo & OTP code
        mail.outbox.clear()
        self.client.post(reverse('team:login'), {
            'email': 'parent@example.com',
            'password': 'ParentPassword123!',
            'remember_me': 'on',
        })
        otp = EmailOTP.objects.get(user=parent, purpose='login', is_used=False)
        self.assertEqual(len(mail.outbox), 1)
        html_alt = mail.outbox[0].alternatives[0][0]
        self.assertIn('background:#ffffff;', html_alt)
        self.assertIn('color:#111111;', html_alt)
        self.assertIn(otp.code, html_alt)
        self.assertIn('С уважение,', html_alt)

        # Complete login -> /account/ has pay button + password toggles
        self.client.post(reverse('team:verify_2fa'), {'action': 'verify', 'code': otp.code})
        account_page = self.client.get(reverse('team:account'))
        self.assertContains(account_page, 'mypos-pay-btn')
        self.assertContains(account_page, 'data-toggle-password="id_current_password"')

        # Test checkout -> sends branded payment receipt email
        mail.outbox.clear()
        self.client.post(reverse('team:checkout_start'), {'billing_month': '2026-12'})
        payment = TrainingPayment.objects.get(user=parent, billing_month='2026-12')
        self.client.post(reverse('team:checkout_order', args=[payment.order_id]), {'action': 'simulate_paid'})
        self.assertEqual(len(mail.outbox), 1)
        self.assertIn(payment.order_id, mail.outbox[0].subject)
        receipt_html = mail.outbox[0].alternatives[0][0]
        self.assertIn('background:#ffffff;', receipt_html)
        self.assertIn('65.00 €', receipt_html)
        self.assertIn('Георги Петров', receipt_html)

        # Dashboard renders password toggles + reminder controls
        self.client.force_login(admin)
        dash = self.client.get(reverse('team:staff_dashboard'))
        self.assertContains(dash, 'data-toggle-password="c_pw"')
        self.assertContains(dash, f'data-toggle-password="edit_pw_{parent.pk}"')
        self.assertContains(dash, 'value="send_reminders"')

    def test_monthly_reminders_run_only_on_first_for_unpaid_and_do_not_duplicate(self):
        paid_parent = UserProfile.objects.create_user(
            egn='MSPAID01',
            full_name='Платил Родител',
            child_full_name='Дете Платил',
            email='paid@example.com',
            password='ParentPassword123!',
            role='player',
            is_approved=True,
        )
        unpaid_parent = UserProfile.objects.create_user(
            egn='MSUNPD01',
            full_name='Неплатил Родител',
            child_full_name='Дете Неплатил',
            email='unpaid@example.com',
            password='ParentPassword123!',
            role='player',
            is_approved=True,
        )
        TrainingPayment.objects.create(
            order_id='MS-202612-PAID01',
            user=paid_parent,
            billing_month='2026-12',
            amount_eur=Decimal('65.00'),
            status='paid',
        )

        # Day 6 -> skipped when only_on_first=True
        with patch('team.reminders.timezone.localdate', return_value=date(2026, 12, 6)):
            skipped = dispatch_monthly_payment_reminders(only_on_first=True)
        self.assertFalse(skipped['ran'])
        self.assertEqual(len(mail.outbox), 0)

        # Day 1 -> sends only to unpaid_parent, not paid_parent
        mail.outbox.clear()
        with patch('team.reminders.timezone.localdate', return_value=date(2026, 12, 1)):
            sent_res = dispatch_monthly_payment_reminders(only_on_first=True)
            repeat_res = dispatch_monthly_payment_reminders(only_on_first=True)

        self.assertTrue(sent_res['ran'])
        self.assertEqual(sent_res['sent'], 1)
        self.assertEqual(repeat_res['sent'], 0)
        self.assertEqual(len(mail.outbox), 1)
        self.assertEqual(mail.outbox[0].to, ['unpaid@example.com'])
        self.assertIn('65.00 €', mail.outbox[0].alternatives[0][0])
        self.assertTrue(MonthlyReminderLog.objects.filter(user=unpaid_parent, billing_month='2026-12').exists())


class PaymentRetentionCoachesAndReceiptTests(TestCase):
    def test_payments_persist_after_account_delete_with_receipt_page_and_coach_access(self):
        owner = UserProfile.objects.create_superuser(
            egn='OWNER00001',
            full_name='Club Owner',
            email='owner@example.com',
            password='OwnerPassword123!',
            role='owner',
        )
        coach = UserProfile.objects.create_user(
            egn='MSCOACH1',
            full_name='Треньор Иван',
            email='coach@example.com',
            password='CoachPassword123!',
            role='coach',
            is_approved=True,
            is_staff=True,
        )
        head_coach = UserProfile.objects.create_user(
            egn='MSHEADC1',
            full_name='Гл. треньор Йордан',
            email='headcoach@example.com',
            password='CoachPassword123!',
            role='head_coach',
            is_approved=True,
            is_staff=True,
        )
        parent = UserProfile.objects.create_user(
            egn='MSPAR999',
            full_name='Мария Николова',
            child_full_name='Калоян Николов',
            email='maria@example.com',
            password='ParentPassword123!',
            role='player',
            training_group='13-16',
            is_approved=True,
        )

        # Parent cannot open /dashboard/, while coach and head_coach CAN
        self.client.force_login(parent)
        self.assertEqual(self.client.get(reverse('team:staff_dashboard')).status_code, 302)

        self.client.force_login(coach)
        self.assertEqual(self.client.get(reverse('team:staff_dashboard')).status_code, 200)

        self.client.force_login(head_coach)
        self.assertEqual(self.client.get(reverse('team:staff_dashboard')).status_code, 200)

        # Create & complete a payment, then delete the parent account as coach
        payment = TrainingPayment.objects.create(
            order_id='MS-202612-KEEP01',
            user=parent,
            billing_month='2026-12',
            amount_eur=Decimal('65.00'),
            status='paid',
        )
        self.client.post(reverse('team:staff_dashboard'), {'action': 'delete_account', 'user_id': parent.pk})
        self.assertFalse(UserProfile.objects.filter(pk=parent.pk).exists())

        payment.refresh_from_db()
        self.assertIsNone(payment.user)
        self.assertEqual(payment.display_payer_name, 'Мария Николова')
        self.assertEqual(payment.display_child_name, 'Калоян Николов')
        self.assertEqual(payment.display_payer_email, 'maria@example.com')

        dash = self.client.get(reverse('team:staff_dashboard'))
        self.assertContains(dash, 'MS-202612-KEEP01')
        self.assertContains(dash, 'Мария Николова')
        self.assertContains(dash, reverse('team:checkout_receipt', args=['MS-202612-KEEP01']))

        receipt = self.client.get(reverse('team:checkout_receipt', args=['MS-202612-KEEP01']))
        self.assertEqual(receipt.status_code, 200)
        self.assertContains(receipt, 'Мария Николова')
        self.assertContains(receipt, 'Калоян Николов')
        self.assertRegex(receipt.content.decode('utf-8'), r'65[.,]00 €')

        # Coach/Head Coach cannot delete Owner account
        self.client.post(reverse('team:staff_dashboard'), {'action': 'delete_account', 'user_id': owner.pk})
        self.assertTrue(UserProfile.objects.filter(pk=owner.pk).exists())

    def test_apps_script_401_returns_helpful_reason(self):
        err = urlerror.HTTPError(
            url='https://script.google.com/macros/s/demo/exec',
            code=401,
            msg='Unauthorized',
            hdrs={},
            fp=BytesIO(b'Unauthorized'),
        )
        with override_settings(
            GOOGLE_SHEETS_WEBHOOK_URL='https://script.google.com/macros/s/demo/exec',
            GOOGLE_SERVICE_ACCOUNT_JSON='',
        ), patch('team.sheets.urlrequest.urlopen', side_effect=err):
            res = sync_members_to_sheet('2026-12')
        self.assertFalse(res['synced'])
        self.assertIn('401', res['reason'])
        self.assertIn('Anyone', res['reason'])

    def test_promo_code_discount_coach_fee_exemption_and_mypos_legal_pages(self):
        coach = UserProfile.objects.create_user(
            egn='MSCOACH2',
            full_name='Треньор Георги',
            email='coach2@example.com',
            password='CoachPassword123!',
            role='coach',
            is_approved=True,
            is_staff=True,
        )
        parent = UserProfile.objects.create_user(
            egn='MSPAR777',
            full_name='Петър Стоянов',
            child_full_name='Даниел Стоянов',
            phone='0899111222',
            email='petar@example.com',
            password='ParentPassword123!',
            role='player',
            training_group='7-12',
            is_approved=True,
        )

        # Coaches do NOT appear in Google Sheet rows & cannot start fee checkout
        _, rows, _ = build_sheet_rows('2026-12')
        self.assertEqual(len(rows), 1)
        self.assertEqual(rows[0][1], 'Петър Стоянов')
        self.assertEqual(rows[0][2], '0899111222')

        self.client.force_login(coach)
        coach_acc = self.client.get(reverse('team:account'))
        self.assertNotContains(coach_acc, 'mypos-pay-btn')
        self.client.post(reverse('team:checkout_start'), {'billing_month': '2026-12'})
        self.assertFalse(TrainingPayment.objects.filter(user=coach).exists())

        # Coach creates promo code STARS10 (10% discount) in admin panel
        self.client.post(reverse('team:staff_dashboard'), {
            'action': 'create_promo',
            'code': 'stars10',
            'discount_type': 'percent',
            'discount_value': '10',
            'max_uses': '5',
        })
        promo = PromoCode.objects.get(code='STARS10')
        self.assertEqual(promo.discount_value, Decimal('10.00'))

        # Parent starts checkout with promo code -> 65.00 - 6.50 = 58.50 EUR
        self.client.force_login(parent)
        self.client.post(reverse('team:checkout_start'), {
            'billing_month': '2026-12',
            'promo_code': 'STARS10',
        })
        payment = TrainingPayment.objects.get(user=parent, billing_month='2026-12')
        self.assertEqual(payment.promo_code, 'STARS10')
        self.assertEqual(payment.discount_eur, Decimal('6.50'))
        self.assertEqual(payment.amount_eur, Decimal('58.50'))

        paid = self.client.post(
            reverse('team:checkout_order', args=[payment.order_id]),
            {'action': 'simulate_paid'},
            follow=True,
        )
        self.assertEqual(paid.status_code, 200)
        self.assertContains(paid, 'Успешно плащане за месечната такса!')
        self.assertContains(paid, 'STARS10')
        promo.refresh_from_db()
        self.assertEqual(promo.used_count, 1)

        # Legal footer, card logos, and Terms/Privacy pages show club contact & support@marevstars.com without placeholders
        home = self.client.get(reverse('team:home'))
        self.assertContains(home, 'support@marevstars.com')
        self.assertNotContains(home, '(X)')
        self.assertNotContains(home, '177117526')
        self.assertContains(home, 'VISA')
        self.assertContains(home, 'Mastercard')
        self.assertContains(home, 'Apple Pay')
        self.assertContains(home, 'Google Pay')

        terms = self.client.get(reverse('team:terms'))
        self.assertContains(terms, 'support@marevstars.com')
        self.assertNotContains(terms, '(X)')
        self.assertContains(terms, 'възстановяване')
        self.assertContains(terms, 'https://kzp.bg/')

        cookies_page = self.client.get(reverse('team:cookies'))
        self.assertContains(cookies_page, 'BG/EN')

        # /account/ only selects month + pay button (promo & terms checkbox moved to checkout)
        from django.conf import settings as dj_settings
        self.assertEqual(dj_settings.SECURE_PROXY_SSL_HEADER, ('HTTP_X_FORWARDED_PROTO', 'https'))
        acc = self.client.get(reverse('team:account'))
        self.assertNotContains(acc, 'name="accept_terms"')
        self.assertNotContains(acc, 'name="promo_code"')

        # Test checkout order page requires Terms checkbox when presented
        self.client.post(reverse('team:checkout_start'), {'billing_month': '2027-01'})
        jan_order = TrainingPayment.objects.get(user=parent, billing_month='2027-01')
        chk_page = self.client.get(reverse('team:checkout_order', args=[jan_order.order_id]))
        self.assertContains(chk_page, 'name="accept_terms"')
        self.assertContains(chk_page, 'name="promo_code"')

        # Promo code can only be used once per person
        reuse_promo = self.client.post(
            reverse('team:checkout_order', args=[jan_order.order_id]),
            {'action': 'apply_promo', 'promo_code': 'STARS10'},
            follow=True,
        )
        self.assertContains(reuse_promo, '1 път на профил')
        jan_order.refresh_from_db()
        self.assertEqual(jan_order.promo_code, '')
        self.assertEqual(jan_order.amount_eur, Decimal('65.00'))

        missing_terms = self.client.post(reverse('team:checkout_order', args=[jan_order.order_id]), {
            'action': 'simulate_paid',
            'terms_presented': '1',
        })
        self.assertRedirects(missing_terms, reverse('team:checkout_order', args=[jan_order.order_id]))

        # Admin panel test_reminder sends sample reminder email to current staff user & no max_uses input
        with override_settings(EMAIL_BACKEND='django.core.mail.backends.locmem.EmailBackend', BREVO_API_KEY=''):
            mail.outbox.clear()
            self.client.force_login(coach)
            dash_page = self.client.get(reverse('team:staff_dashboard'))
            self.assertNotContains(dash_page, 'name="max_uses"')
            rem_resp = self.client.post(reverse('team:staff_dashboard'), {'action': 'test_reminder'})
            self.assertRedirects(rem_resp, reverse('team:staff_dashboard'))
            self.assertEqual(len(mail.outbox), 1)
            self.assertIn('С уважение,', mail.outbox[0].alternatives[0][0])

        self.client.force_login(parent)

        privacy = self.client.get(reverse('team:privacy'))
        self.assertContains(privacy, 'support@marevstars.com')
        self.assertNotContains(privacy, '(X)')
        self.assertContains(privacy, 'myPOS')

        # Opening a second pending checkout tab for an already-paid month auto-cancels it
        dup_pending = TrainingPayment.objects.create(
            order_id='MS-202612-DUP002',
            user=parent,
            billing_month='2026-12',
            amount_eur=Decimal('65.00'),
            status='pending',
        )
        dup_resp = self.client.post(
            reverse('team:checkout_order', args=[dup_pending.order_id]),
            {'action': 'simulate_paid'},
        )
        self.assertRedirects(dup_resp, reverse('team:account'))
        dup_pending.refresh_from_db()
        self.assertEqual(dup_pending.status, 'cancelled')

        # Forgot password via 2FA email OTP resets password cleanly
        self.client.logout()
        with override_settings(EMAIL_BACKEND='django.core.mail.backends.locmem.EmailBackend', BREVO_API_KEY=''):
            mail.outbox.clear()
            forgot_resp = self.client.post(reverse('team:forgot_password'), {'email': 'petar@example.com'})
            self.assertRedirects(forgot_resp, reverse('team:forgot_password_verify'))
            reset_otp = EmailOTP.objects.get(user=parent, purpose='reset_password', is_used=False)
            email_html = mail.outbox[0].alternatives[0][0]
            self.assertIn('С уважение,', email_html)
            self.assertNotIn('⏱', email_html)
            self.assertIn('background:#ffffff;', email_html)
            self.assertNotIn('background:#081929;', email_html)

            bad_check = self.client.post(reverse('team:forgot_password_check_code'), {'code': '000000'})
            self.assertEqual(bad_check.status_code, 200)
            self.assertFalse(bad_check.json()['valid'])

            good_check = self.client.post(reverse('team:forgot_password_check_code'), {'code': reset_otp.code})
            self.assertEqual(good_check.status_code, 200)
            self.assertTrue(good_check.json()['valid'])

            verify_resp = self.client.post(reverse('team:forgot_password_verify'), {
                'action': 'verify',
                'code': reset_otp.code,
                'new_password': 'ForgotResetPass789!',
                'confirm_password': 'ForgotResetPass789!',
            })
            self.assertRedirects(verify_resp, reverse('team:login'))
            parent.refresh_from_db()
            self.assertTrue(parent.check_password('ForgotResetPass789!'))


class NewsTabAndClubNewsTests(TestCase):
    VALID_PNG = (
        b'\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01'
        b'\x08\x02\x00\x00\x00\x90wS\xde\x00\x00\x00\x0cIDATx\x9cc`\x00\x00\x00'
        b'\x02\x00\x01H\xaf\xa4q\x00\x00\x00\x00IEND\xaeB`\x82'
    )

    def test_admin_news_tab_upload_image_and_public_news_pages(self):
        coach = UserProfile.objects.create_user(
            egn='COACHNEWS1',
            full_name='Треньор Новини',
            email='news.coach@example.com',
            password='CoachPassword123!',
            role='coach',
        )
        self.client.force_login(coach)

        # Bad upload rejected safely
        bad = self.client.post(reverse('team:staff_dashboard'), {
            'action': 'create_news',
            'active_tab': 'news',
            'title': 'Лош файл',
            'category': 'Турнир',
            'body': 'Текст',
            'image_file': SimpleUploadedFile('bad.txt', b'not-an-image', content_type='text/plain'),
            'is_published': 'on',
        })
        self.assertRedirects(bad, reverse('team:staff_dashboard') + '?tab=news')
        self.assertEqual(NewsPost.objects.count(), 0)

        # Valid PNG upload works and persists in DB
        ok = self.client.post(reverse('team:staff_dashboard'), {
            'action': 'create_news',
            'active_tab': 'news',
            'title': 'Победа на турнира във Варна',
            'category': 'Турнир',
            'summary': 'Силно представяне на школата.',
            'body': 'Момчетата играха страхотно през целия уикенд.',
            'image_file': SimpleUploadedFile('cup.png', self.VALID_PNG, content_type='image/png'),
            'is_published': 'on',
        })
        self.assertRedirects(ok, reverse('team:staff_dashboard') + '?tab=news')
        post = NewsPost.objects.get(title='Победа на турнира във Варна')
        self.assertEqual(post.image_mime, 'image/png')
        self.assertTrue(post.has_image)

        # Tabbed dashboard renders all 4 tabs and live preview panel cleanly
        dash = self.client.get(reverse('team:staff_dashboard'), {'tab': 'news'})
        self.assertContains(dash, 'data-admin-tab="profiles"')
        self.assertContains(dash, 'data-admin-tab="payments"')
        self.assertContains(dash, 'data-admin-tab="news"')
        self.assertContains(dash, 'data-admin-tab="promos"')
        self.assertContains(dash, 'id="news-preview-headline"')
        self.assertContains(dash, 'id="n_pub"')

        # Public visitor sees news on /, /news/, /news/<id>/, and image endpoint
        self.client.logout()
        home = self.client.get(reverse('team:home'))
        self.assertContains(home, 'Победа на турнира във Варна')

        news_page = self.client.get(reverse('team:news'))
        self.assertContains(news_page, 'Победа на турнира във Варна')
        self.assertContains(news_page, reverse('team:news_image', args=[post.pk]))

        detail = self.client.get(reverse('team:news_detail', args=[post.pk]))
        self.assertEqual(detail.status_code, 200)
        self.assertContains(detail, 'Момчетата играха страхотно през целия уикенд.')

        img_resp = self.client.get(reverse('team:news_image', args=[post.pk]))
        self.assertEqual(img_resp.status_code, 200)
        self.assertEqual(img_resp['Content-Type'], 'image/png')
        self.assertTrue(img_resp.get('ETag'))
        cached_resp = self.client.get(
            reverse('team:news_image', args=[post.pk]),
            HTTP_IF_NONE_MATCH=img_resp['ETag'],
        )
        self.assertEqual(cached_resp.status_code, 304)

        # Hiding/draft hides article and image from public visitors
        self.client.force_login(coach)
        self.client.post(reverse('team:staff_dashboard'), {
            'action': 'toggle_news',
            'active_tab': 'news',
            'news_id': post.pk,
        })
        self.client.logout()
        self.assertEqual(self.client.get(reverse('team:news_detail', args=[post.pk])).status_code, 404)
        self.assertEqual(self.client.get(reverse('team:news_image', args=[post.pk])).status_code, 404)

        # Delete works and public empty-state omits internal admin instructions
        self.client.force_login(coach)
        self.client.post(reverse('team:staff_dashboard'), {
            'action': 'delete_news',
            'active_tab': 'news',
            'news_id': post.pk,
        })
        self.assertEqual(NewsPost.objects.count(), 0)
        self.client.logout()
        empty_news = self.client.get(reverse('team:news'))
        self.assertEqual(empty_news.status_code, 200)
        self.assertNotContains(empty_news, 'треньорите могат да качват')


class SupportAutoReplyAndPortalUITests(TestCase):
    def test_no_chat_widget_inbound_email_autoreply_and_admin_support_tab(self):
        import json
        from .models import SupportTicket

        owner = UserProfile.objects.create_superuser(
            egn='SUP000001',
            full_name='Главен Администратор',
            email='martin@marevstars.com',
            password='SupportPass123!',
        )

        # Public pages and /contact/ have no chat bubble/button, and show support@marevstars.com
        for route in ('team:home', 'team:contact'):
            page = self.client.get(reverse(route))
            self.assertEqual(page.status_code, 200)
            self.assertNotContains(page, 'support-widget')
            self.assertNotContains(page, 'support-open')
            self.assertContains(page, 'support@marevstars.com')

        # Inbound email webhook rejects missing/invalid secret
        with override_settings(SUPPORT_WEBHOOK_SECRET='secret-sup-123'):
            unauth = self.client.post(
                reverse('team:support_inbound_email'),
                data=json.dumps({'from_email': 'parent@example.com', 'subject': 'Тест', 'text': 'Здравейте'}),
                content_type='application/json',
            )
            self.assertEqual(unauth.status_code, 401)

            # Valid inbound email creates ticket & sends automatic confirmation email
            with override_settings(
                EMAIL_BACKEND='django.core.mail.backends.locmem.EmailBackend',
                BREVO_API_KEY='',
                SITE_BASE_URL='https://marevstars.com',
            ):
                mail.outbox.clear()
                inbound = self.client.post(
                    reverse('team:support_inbound_email'),
                    data=json.dumps({
                        'from_email': 'Parent Name <parent.q@example.com>',
                        'subject': 'Пробна тренировка за 10 г.',
                        'text': 'Здравейте, кога можем да дойдем на пробна тренировка?',
                        'message_id': '<msg-1@example.com>',
                    }),
                    content_type='application/json',
                    HTTP_X_SUPPORT_WEBHOOK_SECRET='secret-sup-123',
                )
                self.assertEqual(inbound.status_code, 200)
                data = inbound.json()
                self.assertTrue(data['ok'])
                self.assertTrue(data['autoreply_sent'])
                ticket = SupportTicket.objects.get(pk=data['ticket_id'])
                self.assertEqual(ticket.sender_email, 'parent.q@example.com')
                self.assertEqual(len(mail.outbox), 1)
                self.assertEqual(mail.outbox[0].to, ['parent.q@example.com'])
                self.assertIn(f'[#{ticket.pk}]', mail.outbox[0].subject)
                self.assertIn('background:#ffffff;', mail.outbox[0].alternatives[0][0])
                self.assertNotIn('background:#081a2b;', mail.outbox[0].alternatives[0][0])
                self.assertNotIn('Първата тренировка е безплатна', mail.outbox[0].alternatives[0][0])

                # Admin Panel Support tab displays 3 sections (Waiting Answer, In Progress, Archived)
                self.client.force_login(owner)
                dash = self.client.get(reverse('team:staff_dashboard'), {'tab': 'support'})
                self.assertEqual(dash.status_code, 200)
                self.assertContains(dash, 'data-admin-tab="support"')
                self.assertContains(dash, 'data-support-sec="waiting"')
                self.assertContains(dash, 'data-support-sec="progress"')
                self.assertContains(dash, 'data-support-sec="archived"')
                self.assertContains(dash, 'parent.q@example.com')

                mail.outbox.clear()
                reply_resp = self.client.post(reverse('team:staff_dashboard'), {
                    'action': 'support_reply',
                    'active_tab': 'support',
                    'support_sec': 'waiting',
                    'ticket_id': ticket.pk,
                    'reply_text': 'Заповядайте в понеделник от 18:00 на СК Студентска!',
                })
                self.assertRedirects(reply_resp, reverse('team:staff_dashboard') + '?tab=support&ssec=waiting')
                ticket.refresh_from_db()
                self.assertEqual(ticket.status, 'handled')
                self.assertEqual(len(mail.outbox), 1)
                self.assertEqual(mail.outbox[0].to, ['parent.q@example.com'])
                self.assertIn('Заповядайте в понеделник', mail.outbox[0].alternatives[0][0])
                self.assertNotIn('white-space:pre-wrap', mail.outbox[0].alternatives[0][0])

                # Gmail reply referencing thread moves ticket back to Waiting Answer and strips quote history
                reply_inbound = self.client.post(
                    reverse('team:support_inbound_email'),
                    data=json.dumps({
                        'from_email': 'parent.q@example.com',
                        'subject': 'Re: Пробна тренировка за 10 г.',
                        'in_reply_to': '<msg-1@example.com>',
                        'references': '<msg-1@example.com>',
                        'text': 'Благодаря, ще бъдем там!\n\nOn Tue, Dec 8, 2026 at 8:00 PM Marev Stars wrote:\n> Заповядайте',
                        'message_id': '<msg-2@example.com>',
                    }),
                    content_type='application/json',
                    HTTP_X_SUPPORT_WEBHOOK_SECRET='secret-sup-123',
                )
                self.assertEqual(reply_inbound.status_code, 200)
                self.assertEqual(reply_inbound.json()['action'], 'appended')
                ticket.refresh_from_db()
                self.assertEqual(ticket.status, 'active')
                self.assertEqual(ticket.messages.order_by('-pk').first().text, 'Благодаря, ще бъдем там!')

                # Marking status Изпълнен closes ticket & sends automatic closed email in the same thread
                mail.outbox.clear()
                close_resp = self.client.post(reverse('team:staff_dashboard'), {
                    'action': 'support_close',
                    'active_tab': 'support',
                    'support_sec': 'progress',
                    'ticket_id': ticket.pk,
                })
                self.assertRedirects(close_resp, reverse('team:staff_dashboard') + '?tab=support&ssec=progress')
                ticket.refresh_from_db()
                self.assertEqual(ticket.status, 'archived')
                self.assertEqual(ticket.get_status_display(), 'Изпълнен')
                self.assertEqual(len(mail.outbox), 1)
                self.assertEqual(mail.outbox[0].to, ['parent.q@example.com'])
                self.assertIn(f'[#{ticket.pk}]', mail.outbox[0].subject)
                self.assertIn('Изпълнен', mail.outbox[0].alternatives[0][0])

                # Replying by email to a closed ticket sends automatic "already closed" reply
                mail.outbox.clear()
                re_inbound = self.client.post(
                    reverse('team:support_inbound_email'),
                    data=json.dumps({
                        'from_email': 'parent.q@example.com',
                        'subject': f'Re: [#{ticket.pk}] Пробна тренировка за 10 г.',
                        'text': 'Още нещо...',
                    }),
                    content_type='application/json',
                    HTTP_X_SUPPORT_WEBHOOK_SECRET='secret-sup-123',
                )
                self.assertEqual(re_inbound.status_code, 200)
                self.assertEqual(re_inbound.json()['action'], 'already_closed_autoreply')
                self.assertEqual(len(mail.outbox), 1)
                self.assertIn('приключен', mail.outbox[0].alternatives[0][0])


class PlayersAndTurnstileTests(TestCase):
    VALID_PNG = (
        b'\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01'
        b'\x08\x02\x00\x00\x00\x90wS\xde\x00\x00\x00\x0cIDATx\x9cc`\x00\x00\x00'
        b'\x02\x00\x01H\xaf\xa4q\x00\x00\x00\x00IEND\xaeB`\x82'
    )

    def test_admin_players_tab_live_3_card_preview_and_public_players_page(self):
        coach = UserProfile.objects.create_user(
            egn='COACHPL1',
            full_name='Треньор Играчи',
            email='players.coach@example.com',
            password='CoachPassword123!',
            role='coach',
        )
        self.client.force_login(coach)

        dash = self.client.get(reverse('team:staff_dashboard'), {'tab': 'players'})
        self.assertEqual(dash.status_code, 200)
        self.assertContains(dash, 'data-admin-tab="players"')
        self.assertContains(dash, 'player-preview-grid')

        add_resp = self.client.post(reverse('team:staff_dashboard'), {
            'action': 'create_player',
            'active_tab': 'players',
            'full_name': 'Никола Димитров',
            'jersey_number': '10',
            'position': 'Нападател',
            'age_group': '7-12',
            'bio': 'Бързо крило с точен удар.',
            'photo_file': SimpleUploadedFile('player.png', self.VALID_PNG, content_type='image/png'),
            'is_active': 'on',
        })
        self.assertRedirects(add_resp, reverse('team:staff_dashboard') + '?tab=players')
        player = Player.objects.get(full_name='Никола Димитров')
        self.assertEqual(player.jersey_number, 10)

        self.client.logout()
        public_players = self.client.get(reverse('team:players'))
        self.assertEqual(public_players.status_code, 200)
        self.assertContains(public_players, 'Никола Димитров')
        self.assertContains(public_players, reverse('team:player_image', args=[player.pk]))
        self.assertContains(public_players, 'players-grid')

        img_resp = self.client.get(reverse('team:player_image', args=[player.pk]))
        self.assertEqual(img_resp.status_code, 200)
        self.assertEqual(img_resp['Content-Type'], 'image/png')

        self.client.force_login(coach)
        self.client.post(reverse('team:staff_dashboard'), {
            'action': 'toggle_player',
            'active_tab': 'players',
            'player_id': player.pk,
        })
        self.client.logout()
        self.assertEqual(self.client.get(reverse('team:player_image', args=[player.pk])).status_code, 404)
        self.assertNotContains(self.client.get(reverse('team:players')), 'Никола Димитров')

        self.client.force_login(coach)
        self.client.post(reverse('team:staff_dashboard'), {
            'action': 'delete_player',
            'active_tab': 'players',
            'player_id': player.pk,
        })
        self.assertEqual(Player.objects.count(), 0)

    def test_turnstile_enforces_login_and_checkout_when_configured(self):
        import json

        parent = UserProfile.objects.create_user(
            egn='TURN00001',
            full_name='Тест Родител',
            email='turnstile@example.com',
            password='TurnstilePass123!',
            role='player',
            is_approved=True,
        )
        with override_settings(
            TURNSTILE_SITEKEY='1x00000000000000000000AA',
            TURNSTILE_SECRET='1x0000000000000000000000000000000AA',
            TURNSTILE_HOSTNAMES=['marevstars.com'],
            DEBUG=False,
        ):
            login_page = self.client.get(reverse('team:login'))
            self.assertContains(login_page, 'cf-turnstile')
            self.assertContains(login_page, 'data-action="login"')

            # Reject when missing token
            blocked = self.client.post(reverse('team:login'), {
                'email': 'turnstile@example.com',
                'password': 'TurnstilePass123!',
            })
            self.assertEqual(blocked.status_code, 200)
            self.assertNotIn('pending_2fa_user_id', self.client.session)

            # Reject when siteverify reports wrong action or untrusted hostname
            class _FakeResp:
                status = 200

                def __init__(self, payload):
                    self._raw = json.dumps(payload).encode('utf-8')

                def read(self):
                    return self._raw

                def __enter__(self):
                    return self

                def __exit__(self, *args):
                    return False

            with patch('team.portal.urlrequest.urlopen', return_value=_FakeResp({
                'success': True, 'action': 'login', 'hostname': 'evil.example.com',
            })):
                wrong_host = self.client.post(reverse('team:login'), {
                    'email': 'turnstile@example.com',
                    'password': 'TurnstilePass123!',
                    'cf-turnstile-response': 'tok-123',
                })
                self.assertEqual(wrong_host.status_code, 200)
                self.assertNotIn('pending_2fa_user_id', self.client.session)

            # Accept when success=True, action matches, and hostname is in allowlist
            with patch('team.portal.urlrequest.urlopen', return_value=_FakeResp({
                'success': True, 'action': 'login', 'hostname': 'marevstars.com',
            })):
                ok_login = self.client.post(reverse('team:login'), {
                    'email': 'turnstile@example.com',
                    'password': 'TurnstilePass123!',
                    'cf-turnstile-response': 'tok-ok',
                })
                self.assertRedirects(ok_login, reverse('team:verify_2fa'))

            # Checkout verifies Turnstile too
            self.client.force_login(parent)
            order = TrainingPayment.objects.create(
                order_id='MS-202612-TS01',
                user=parent,
                payer_name=parent.full_name,
                payer_email=parent.email,
                billing_month='2026-12',
                amount_eur=Decimal('65.00'),
                status='pending',
            )
            co_page = self.client.get(reverse('team:checkout_order', args=[order.order_id]))
            self.assertContains(co_page, 'cf-turnstile')
            self.assertContains(co_page, 'data-action="checkout"')

            blocked_co = self.client.post(reverse('team:checkout_order', args=[order.order_id]), {
                'action': 'simulate_paid',
                'terms_presented': '1',
                'accept_terms': 'on',
            })
            self.assertRedirects(blocked_co, reverse('team:checkout_order', args=[order.order_id]))
            order.refresh_from_db()
            self.assertEqual(order.status, 'pending')

            with patch('team.portal.urlrequest.urlopen', return_value=_FakeResp({
                'success': True, 'action': 'checkout', 'hostname': 'marevstars.com',
            })):
                ok_co = self.client.post(reverse('team:checkout_order', args=[order.order_id]), {
                    'action': 'simulate_paid',
                    'terms_presented': '1',
                    'accept_terms': 'on',
                    'cf-turnstile-response': 'tok-co-ok',
                })
                self.assertRedirects(ok_co, f"{reverse('team:checkout_receipt', args=[order.order_id])}?paid=1")
                order.refresh_from_db()
                self.assertEqual(order.status, 'paid')
