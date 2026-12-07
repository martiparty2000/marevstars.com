import os
import secrets
import threading
import time
from threading import Lock

from django.core.management import call_command
from django.db import connection
from django.db.utils import OperationalError
from django.utils import timezone


class EnsureDatabaseReadyMiddleware:
    """Ensure required tables, initial admin, and 1st-of-month reminders run."""

    _migrate_lock = Lock()
    _admin_lock = Lock()
    _reminder_lock = Lock()
    _verified_dbs = set()
    _admin_bootstrapped = False
    _last_reminder_check_ts = 0.0

    def __init__(self, get_response):
        self.get_response = get_response

    def __call__(self, request):
        self.ensure_database()
        self.ensure_initial_support_admin()
        self.ensure_monthly_reminders(request)
        return self.get_response(request)

    def ensure_database(self):
        db_key = (connection.alias, str(connection.settings_dict.get('NAME') or ''))
        if db_key in self._verified_dbs:
            return
        required = {
            'team_userprofile',
            'team_supportticket',
            'team_supportmessage',
            'team_emailotp',
            'team_trainingpayment',
            'team_monthlyreminderlog',
            'team_promocode',
            'team_newspost',
        }
        try:
            tables = set(connection.introspection.table_names())
            if required <= tables:
                self._verified_dbs.add(db_key)
                return
        except (OperationalError, Exception):
            pass
        with self._migrate_lock:
            if db_key in self._verified_dbs:
                return
            try:
                tables = set(connection.introspection.table_names())
                if required <= tables:
                    self._verified_dbs.add(db_key)
                    return
            except (OperationalError, Exception):
                pass
            call_command('migrate', verbosity=0, interactive=False, run_syncdb=True, no_input=True)
            self._verified_dbs.add(db_key)

    def ensure_initial_support_admin(self):
        if EnsureDatabaseReadyMiddleware._admin_bootstrapped:
            return
        with self._admin_lock:
            if EnsureDatabaseReadyMiddleware._admin_bootstrapped:
                return
            email = os.environ.get('INITIAL_ADMIN_EMAIL', '').strip()
            password = os.environ.get('INITIAL_ADMIN_PASSWORD', '')
            if not all((email, password)):
                print('[init-admin] INITIAL_ADMIN_EMAIL or INITIAL_ADMIN_PASSWORD is not set.', flush=True)
                EnsureDatabaseReadyMiddleware._admin_bootstrapped = True
                return
            try:
                from .models import UserProfile
                existing = UserProfile.objects.filter(email__iexact=email).first()
                if existing is None:
                    egn = (os.environ.get('INITIAL_ADMIN_EGN') or 'OWNER00001').strip()[:10] or 'OWNER00001'
                    while UserProfile.objects.filter(egn=egn).exists():
                        egn = ('OWN' + secrets.token_hex(4).upper())[:10]
                    name = (os.environ.get('INITIAL_ADMIN_NAME') or 'Martin Dimitrov').strip()
                    UserProfile.objects.create_superuser(
                        egn=egn,
                        full_name=name,
                        email=email,
                        password=password,
                        email_2fa_enabled=True,
                    )
                    print(f'[init-admin] Created owner account for {email}.', flush=True)
                else:
                    changed = False
                    if not (existing.is_staff and existing.is_superuser and existing.is_approved and existing.is_active and existing.role == 'owner'):
                        existing.is_staff = True
                        existing.is_superuser = True
                        existing.is_approved = True
                        existing.is_active = True
                        existing.role = 'owner'
                        existing.email_2fa_enabled = True
                        changed = True
                    if not existing.check_password(password) or os.environ.get('INITIAL_ADMIN_RESET', '').lower() == 'true':
                        existing.set_password(password)
                        changed = True
                        print(f'[init-admin] Synced password for owner {email}.', flush=True)
                    if changed:
                        existing.save()
                    print(
                        f'[init-admin] Owner {email} exists (active={existing.is_active}, pw_matches={existing.check_password(password)}).',
                        flush=True,
                    )
                EnsureDatabaseReadyMiddleware._admin_bootstrapped = True
            except Exception as exc:
                print(f'[init-admin] FAILED: {exc!r}', flush=True)

    def ensure_monthly_reminders(self, request):
        if request.path.startswith('/static/'):
            return
        db_name = str(connection.settings_dict.get('NAME', ''))
        if 'memory' in db_name:
            return
        if timezone.localdate().day != 1:
            return
        now_ts = time.monotonic()
        if now_ts - EnsureDatabaseReadyMiddleware._last_reminder_check_ts < 1800:
            return
        with self._reminder_lock:
            now_ts = time.monotonic()
            if now_ts - EnsureDatabaseReadyMiddleware._last_reminder_check_ts < 1800:
                return
            EnsureDatabaseReadyMiddleware._last_reminder_check_ts = now_ts
        try:
            base_url = request.build_absolute_uri('/').rstrip('/')
        except Exception:
            base_url = ''
        threading.Thread(
            target=self._run_first_of_month_reminders,
            args=(base_url,),
            daemon=True,
        ).start()

    @staticmethod
    def _run_first_of_month_reminders(base_url=''):
        try:
            from .reminders import dispatch_monthly_payment_reminders

            dispatch_monthly_payment_reminders(only_on_first=True, base_url=base_url)
        except Exception as exc:
            print(f'[monthly-reminder] FAILED: {exc!r}', flush=True)
