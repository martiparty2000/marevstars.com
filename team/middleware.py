import os
import secrets
from threading import Lock

from django.core.management import call_command
from django.db import connection
from django.db.utils import OperationalError


class EnsureDatabaseReadyMiddleware:
    """Ensure required tables and an optional first support admin exist."""

    _migrate_lock = Lock()
    _admin_lock = Lock()
    _admin_bootstrapped = False

    def __init__(self, get_response):
        self.get_response = get_response

    def __call__(self, request):
        self.ensure_database()
        self.ensure_initial_support_admin()
        return self.get_response(request)

    def ensure_database(self):
        try:
            tables = set(connection.introspection.table_names())
            if {'team_userprofile', 'team_supportticket', 'team_supportmessage', 'team_emailotp', 'team_trainingpayment'} <= tables:
                return
        except (OperationalError, Exception):
            pass
        with self._migrate_lock:
            try:
                tables = set(connection.introspection.table_names())
                if {'team_userprofile', 'team_supportticket', 'team_supportmessage', 'team_emailotp', 'team_trainingpayment'} <= tables:
                    return
            except (OperationalError, Exception):
                pass
            call_command('migrate', verbosity=0, interactive=False, run_syncdb=True, no_input=True)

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
