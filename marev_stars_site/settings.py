from pathlib import Path
import os

try:
    import dj_database_url
except Exception:
    dj_database_url = None

BASE_DIR = Path(__file__).resolve().parent.parent

SECRET_KEY = os.environ.get('DJANGO_SECRET_KEY', 'development-only-change-me')
DEBUG = os.environ.get('DEBUG', 'False').lower() == 'true'
extra_hosts = [h.strip() for h in os.environ.get('DJANGO_ALLOWED_HOSTS', '').split(',') if h.strip()]
ALLOWED_HOSTS = ['.onrender.com', 'localhost', '127.0.0.1', *extra_hosts]
extra_csrf = [o.strip() for o in os.environ.get('DJANGO_CSRF_TRUSTED_ORIGINS', '').split(',') if o.strip()]
CSRF_TRUSTED_ORIGINS = ['https://*.onrender.com', *extra_csrf]
SECURE_PROXY_SSL_HEADER = ('HTTP_X_FORWARDED_PROTO', 'https')
SECURE_CONTENT_TYPE_NOSNIFF = True
SECURE_REFERRER_POLICY = 'strict-origin-when-cross-origin'

INSTALLED_APPS = [
    'team.apps.TeamConfig',
    'django.contrib.admin',
    'django.contrib.auth',
    'django.contrib.contenttypes',
    'django.contrib.sessions',
    'django.contrib.messages',
    'django.contrib.staticfiles',
]

MIDDLEWARE = [
    'django.middleware.security.SecurityMiddleware',
    'whitenoise.middleware.WhiteNoiseMiddleware',
    'django.middleware.gzip.GZipMiddleware',
    'django.contrib.sessions.middleware.SessionMiddleware',
    'django.middleware.common.CommonMiddleware',
    'django.middleware.csrf.CsrfViewMiddleware',
    'django.contrib.auth.middleware.AuthenticationMiddleware',
    'django.contrib.messages.middleware.MessageMiddleware',
    'django.middleware.clickjacking.XFrameOptionsMiddleware',
    'team.middleware.EnsureDatabaseReadyMiddleware',
]

ROOT_URLCONF = 'marev_stars_site.urls'

TEMPLATES = [{
    'BACKEND': 'django.template.backends.django.DjangoTemplates',
    'DIRS': [BASE_DIR / 'templates'],
    'APP_DIRS': True,
    'OPTIONS': {
        'context_processors': [
            'django.template.context_processors.debug',
            'django.template.context_processors.request',
            'django.contrib.auth.context_processors.auth',
            'django.contrib.messages.context_processors.messages',
            'team.context_processors.pending_approvals_processor',
            'team.context_processors.site_language_processor',
        ],
    },
}]

WSGI_APPLICATION = 'marev_stars_site.wsgi.application'

database_url = os.environ.get('DATABASE_URL')
if dj_database_url and database_url:
    use_db_ssl = (
        os.environ.get('DB_SSL_REQUIRE', 'true').lower() == 'true'
        and '127.0.0.1' not in database_url
        and 'localhost' not in database_url
    )
    DATABASES = {'default': dj_database_url.parse(database_url, conn_max_age=600, ssl_require=use_db_ssl)}
else:
    DATABASES = {'default': {'ENGINE': 'django.db.backends.sqlite3', 'NAME': BASE_DIR / 'db.sqlite3'}}

AUTH_USER_MODEL = 'team.UserProfile'

LANGUAGE_CODE = 'bg'
TIME_ZONE = 'Europe/Sofia'
USE_I18N = True
USE_TZ = True
LANGUAGES = [
    ('bg', 'Bulgarian'),
    ('en', 'English'),
]
SITE_BASE_URL = os.environ.get('SITE_BASE_URL', 'https://marevstars-com.onrender.com').rstrip('/')

STATIC_URL = '/static/'
STATICFILES_DIRS = [BASE_DIR / 'team/static']
STATIC_ROOT = BASE_DIR / 'staticfiles'
WHITENOISE_MAX_AGE = 60 * 60 * 24 * 365
CACHES = {
    'default': {
        'BACKEND': 'django.core.cache.backends.locmem.LocMemCache',
        'LOCATION': 'marev-stars-cache',
    }
}
STORAGES = {
    'default': {
        'BACKEND': 'django.core.files.storage.FileSystemStorage',
    },
    'staticfiles': {
        'BACKEND': 'whitenoise.storage.CompressedManifestStaticFilesStorage',
    },
}

# Email notifications for Support tickets that are waiting for a consultant.
EMAIL_BACKEND = 'django.core.mail.backends.smtp.EmailBackend'
EMAIL_HOST = os.environ.get('EMAIL_HOST', 'smtp.gmail.com')
EMAIL_PORT = int(os.environ.get('EMAIL_PORT', '587'))
EMAIL_USE_TLS = os.environ.get('EMAIL_USE_TLS', 'True').lower() == 'true'
EMAIL_TIMEOUT = int(os.environ.get('EMAIL_TIMEOUT', '10'))
EMAIL_HOST_USER = os.environ.get('EMAIL_HOST_USER', 'support@marevstars.com')
EMAIL_HOST_PASSWORD = os.environ.get('EMAIL_HOST_PASSWORD', '')
DEFAULT_FROM_EMAIL = os.environ.get('DEFAULT_FROM_EMAIL', EMAIL_HOST_USER)
SUPPORT_NOTIFICATION_EMAIL = os.environ.get('SUPPORT_NOTIFICATION_EMAIL', 'support@marevstars.com')

# Brevo / SMTP sender identity
BREVO_API_KEY = os.environ.get('BREVO_API_KEY', '')
BREVO_SENDER_EMAIL = os.environ.get('BREVO_SENDER_EMAIL', 'support@marevstars.com')
BREVO_SENDER_NAME = os.environ.get('BREVO_SENDER_NAME', 'Marev Stars')
SUPPORT_WEBHOOK_SECRET = os.environ.get('SUPPORT_WEBHOOK_SECRET', '')

# Auth & persistent session duration (stay signed in across browser restarts for 30 days)
LOGIN_URL = 'team:login'
SESSION_COOKIE_AGE = 60 * 60 * 24 * 30
SESSION_EXPIRE_AT_BROWSER_CLOSE = False
SESSION_SAVE_EVERY_REQUEST = True
SESSION_COOKIE_HTTPONLY = True
SESSION_COOKIE_SAMESITE = 'Lax'
if not DEBUG and (os.environ.get('RENDER') or os.environ.get('RENDER_EXTERNAL_HOSTNAME') or database_url):
    SESSION_COOKIE_SECURE = True
    CSRF_COOKIE_SECURE = True

# myPOS Checkout configuration (set these in environment variables when ready)
MYPOS_CHECKOUT_URL = os.environ.get('MYPOS_CHECKOUT_URL', 'https://www.mypos.com/vmp/checkout')
MYPOS_SID = os.environ.get('MYPOS_SID', '')
MYPOS_WALLET_NUMBER = os.environ.get('MYPOS_WALLET_NUMBER', '')
MYPOS_KEY_INDEX = os.environ.get('MYPOS_KEY_INDEX', '1')
MYPOS_PRIVATE_KEY = os.environ.get('MYPOS_PRIVATE_KEY', '')
MYPOS_PUBLIC_CERT = os.environ.get('MYPOS_PUBLIC_CERT', '')
MONTHLY_FEE_EUR = os.environ.get('MONTHLY_FEE_EUR', '65.00')

# Google Sheets sync for kids, parents & monthly payments
GOOGLE_SHEET_ID = os.environ.get('GOOGLE_SHEET_ID', '1EatlRH_GqvFWjjM_MZynOFghE_ErZlRTyn03p3HjZSk')
GOOGLE_SHEET_TAB = os.environ.get('GOOGLE_SHEET_TAB', '')
GOOGLE_SERVICE_ACCOUNT_JSON = os.environ.get('GOOGLE_SERVICE_ACCOUNT_JSON', '')
GOOGLE_SHEETS_WEBHOOK_URL = os.environ.get('GOOGLE_SHEETS_WEBHOOK_URL', '')
GOOGLE_SHEETS_WEBHOOK_SECRET = os.environ.get('GOOGLE_SHEETS_WEBHOOK_SECRET', '')

# Cloudflare Turnstile ("I am not a robot") — active on Login & Checkout when configured
TURNSTILE_SITEKEY = os.environ.get('TURNSTILE_SITEKEY', '').strip()
TURNSTILE_SECRET = os.environ.get('TURNSTILE_SECRET', '').strip()
TURNSTILE_HOSTNAMES = [
    h.strip().lower()
    for h in os.environ.get('TURNSTILE_HOSTNAMES', '').split(',')
    if h.strip()
]
