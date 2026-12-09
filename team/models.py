import uuid
from decimal import Decimal

from django.conf import settings
from django.db import models
from django.db.models import Q
from django.contrib.auth.models import AbstractUser, BaseUserManager
from typing import ClassVar
from django.utils import timezone

class UserProfileManager(BaseUserManager):
    def create_user(self, egn, full_name, email, password=None, **extra_fields):
        if not egn:
            raise ValueError('The EGN field must be set')
        email = self.normalize_email(email)
        
        extra_fields.setdefault('username', egn)
        
        user = self.model(egn=egn, full_name=full_name, email=email, **extra_fields)
        user.set_password(password)
        user.save(using=self._db)
        return user

    def create_superuser(self, egn, full_name, email, password=None, **extra_fields):
        extra_fields.setdefault('is_staff', True)
        extra_fields.setdefault('is_superuser', True)
        extra_fields.setdefault('is_approved', True)
        extra_fields.setdefault('role', 'owner')

        if extra_fields.get('is_staff') is not True:
            raise ValueError('Superuser must have is_staff=True.')
        if extra_fields.get('is_superuser') is not True:
            raise ValueError('Superuser must have is_superuser=True.')

        return self.create_user(egn, full_name, email, password, **extra_fields)


class UserProfile(AbstractUser):
    ROLE_CHOICES = (
        ('player', 'Player'),
        ('coach', 'Coach'),
        ('head_coach', 'Head Coach'),
        ('owner', 'Owner'),
    )
    # one canonical role field with default and choices
    role = models.CharField(max_length=15, choices=ROLE_CHOICES, default='player')
    # ... rest of your fields
    
    # Custom fields with explicit type definitions for Pylance
    username = models.CharField(max_length=150, unique=True, blank=True, null=True)
    full_name = models.CharField(max_length=255, help_text="Your 3 names")
    egn = models.CharField(max_length=10, unique=True, verbose_name="ЕГН")
    date_of_birth = models.DateField(null=True, blank=True)
    bio = models.TextField(blank=True, max_length=500)
    is_approved = models.BooleanField(default=False)

    # Parent linking fields
    child_egn = models.CharField(max_length=10, blank=True, null=True)
    child_full_name = models.CharField(max_length=255, blank=True, null=True)
    phone = models.CharField(max_length=30, blank=True)
    training_group = models.CharField(max_length=20, blank=True)
    email_2fa_enabled = models.BooleanField(default=True)

    # Link the custom manager cleanly
    objects: ClassVar[UserProfileManager] = UserProfileManager() # type: ignore

    USERNAME_FIELD = 'egn'
    REQUIRED_FIELDS = ['full_name', 'email']

    class Meta:
        db_table = 'team_userprofile'
        verbose_name = 'User Profile'
        verbose_name_plural = 'User Profiles'

    def __str__(self) -> str:
        role_display = getattr(self, 'get_role_display', lambda: self.role)()
        return f"{self.full_name} ({role_display})"


class ApprovalLog(models.Model):
    ACTION_CHOICES = (
        ('approve', 'Approve'),
        ('deny', 'Deny'),
        ('delete', 'Delete'),
        ('role_change', 'Role Change'),
    )
    actor = models.ForeignKey('team.UserProfile', related_name='actions', on_delete=models.SET_NULL, null=True, blank=True)
    target = models.ForeignKey('team.UserProfile', related_name='target_logs', on_delete=models.SET_NULL, null=True, blank=True)
    action = models.CharField(max_length=20, choices=ACTION_CHOICES)
    note = models.TextField(blank=True)
    timestamp = models.DateTimeField(default=timezone.now)

    class Meta:
        ordering = ['-timestamp']

    def get_action_display(self) -> str:
        return dict(self.ACTION_CHOICES).get(self.action, self.action)

    def __str__(self) -> str:
        actor = self.actor.full_name if self.actor else 'System'
        action = self.get_action_display()
        target_name = self.target.full_name if self.target else "Unknown"
        return f"{action} - {target_name} by {actor} at {self.timestamp.isoformat()}"


class SupportTicket(models.Model):
    STATUS_CHOICES = (
        ('active', 'Ново'),
        ('handled', 'В процес'),
        ('archived', 'Изпълнен'),
    )

    public_id = models.UUIDField(default=uuid.uuid4, unique=True, editable=False)
    title = models.CharField(max_length=120, default='Ново запитване')
    sender_email = models.EmailField(blank=True)
    email_subject = models.CharField(max_length=255, blank=True)
    email_message_id = models.CharField(max_length=255, blank=True)
    status = models.CharField(max_length=12, choices=STATUS_CHOICES, default='active')
    escalated = models.BooleanField(default=False)
    created_at = models.DateTimeField(auto_now_add=True)
    updated_at = models.DateTimeField(auto_now=True)

    class Meta:
        ordering = ['-updated_at']

    def __str__(self):
        return f"Support #{self.pk} ({self.get_status_display()})"


class SupportMessage(models.Model):
    AUTHOR_CHOICES = (
        ('visitor', 'Посетител'),
        ('bot', 'Автоматичен отговор'),
        ('staff', 'Екип'),
    )

    ticket = models.ForeignKey(SupportTicket, related_name='messages', on_delete=models.CASCADE)
    author_type = models.CharField(max_length=10, choices=AUTHOR_CHOICES)
    author = models.ForeignKey(settings.AUTH_USER_MODEL, null=True, blank=True, on_delete=models.SET_NULL)
    text = models.TextField(max_length=2000)
    created_at = models.DateTimeField(auto_now_add=True)

    class Meta:
        ordering = ['created_at']


class Fixture(models.Model):
    round_number = models.PositiveSmallIntegerField(unique=True)
    match_date = models.DateField()
    match_time = models.TimeField()
    home_team = models.CharField(max_length=120)
    away_team = models.CharField(max_length=120)
    venue = models.CharField(max_length=120, blank=True)
    home_score = models.PositiveSmallIntegerField(null=True, blank=True)
    away_score = models.PositiveSmallIntegerField(null=True, blank=True)
    updated_at = models.DateTimeField(auto_now=True)

    class Meta:
        ordering = ['match_date', 'match_time']

    @property
    def is_home_match(self):
        return self.home_team == 'ФК Марев Старс (U15)'

    @property
    def has_result(self):
        return self.home_score is not None and self.away_score is not None

    def __str__(self):
        return f'Кръг {self.round_number}: {self.home_team} – {self.away_team}'


class EmailOTP(models.Model):
    PURPOSE_CHOICES = (
        ('login', 'Вход'),
        ('change_email', 'Смяна на имейл'),
        ('change_password', 'Смяна на парола'),
        ('reset_password', 'Възстановяване на парола'),
    )

    user = models.ForeignKey(settings.AUTH_USER_MODEL, related_name='email_otps', on_delete=models.CASCADE)
    purpose = models.CharField(max_length=20, choices=PURPOSE_CHOICES, default='login')
    target_email = models.EmailField(blank=True)
    code = models.CharField(max_length=6)
    remember_me = models.BooleanField(default=True)
    created_at = models.DateTimeField(auto_now_add=True)
    expires_at = models.DateTimeField()
    attempts = models.PositiveSmallIntegerField(default=0)
    is_used = models.BooleanField(default=False)

    class Meta:
        ordering = ['-created_at']

    def is_valid(self):
        return not self.is_used and self.attempts < 5 and timezone.now() <= self.expires_at


class TrainingPayment(models.Model):
    STATUS_CHOICES = (
        ('pending', 'Очаква плащане'),
        ('paid', 'Платено'),
        ('cancelled', 'Отказано'),
        ('failed', 'Неуспешно'),
    )

    order_id = models.CharField(max_length=40, unique=True)
    user = models.ForeignKey(settings.AUTH_USER_MODEL, related_name='payments', on_delete=models.SET_NULL, null=True, blank=True)
    payer_name = models.CharField(max_length=255, blank=True)
    payer_email = models.EmailField(blank=True)
    child_name = models.CharField(max_length=255, blank=True)
    training_group = models.CharField(max_length=20, blank=True)
    billing_month = models.CharField(max_length=7)
    amount_eur = models.DecimalField(max_digits=8, decimal_places=2, default=Decimal('65.00'))
    promo_code = models.CharField(max_length=32, blank=True)
    discount_eur = models.DecimalField(max_digits=8, decimal_places=2, default=Decimal('0.00'))
    provider = models.CharField(max_length=20, default='mypos')
    status = models.CharField(max_length=20, choices=STATUS_CHOICES, default='pending')
    provider_ref = models.CharField(max_length=120, blank=True)
    created_at = models.DateTimeField(auto_now_add=True)
    paid_at = models.DateTimeField(null=True, blank=True)

    class Meta:
        ordering = ['-created_at']

    def sync_user_snapshot(self):
        if self.user_id and self.user:
            self.payer_name = self.user.full_name or self.payer_name
            self.payer_email = self.user.email or self.payer_email
            self.child_name = self.user.child_full_name or self.child_name
            self.training_group = self.user.training_group or self.training_group

    def save(self, *args, **kwargs):
        if self.user_id and not (self.payer_name and self.payer_email):
            self.sync_user_snapshot()
        super().save(*args, **kwargs)

    @property
    def display_payer_name(self):
        if self.user:
            return self.user.full_name
        return self.payer_name or 'Изтрит профил'

    @property
    def display_payer_email(self):
        if self.user and self.user.email:
            return self.user.email
        return self.payer_email

    @property
    def display_child_name(self):
        if self.user and self.user.child_full_name:
            return self.user.child_full_name
        return self.child_name

    @property
    def display_group(self):
        if self.user and self.user.training_group:
            return self.user.training_group
        return self.training_group

    @property
    def display_time(self):
        return self.paid_at or self.created_at

    @property
    def is_account_deleted(self):
        return self.user_id is None

    def __str__(self):
        label = self.display_payer_email or self.display_payer_name
        return f'{self.order_id} ({label} · {self.billing_month} · {self.status})'


class MonthlyReminderLog(models.Model):
    user = models.ForeignKey(settings.AUTH_USER_MODEL, related_name='monthly_reminders', on_delete=models.CASCADE)
    billing_month = models.CharField(max_length=7)
    method = models.CharField(max_length=20, blank=True)
    sent_at = models.DateTimeField(auto_now_add=True)

    class Meta:
        ordering = ['-sent_at']
        constraints = [
            models.UniqueConstraint(fields=['user', 'billing_month'], name='uniq_monthly_reminder_user_month'),
        ]

    def __str__(self):
        return f'{self.billing_month} -> {self.user.email or self.user.egn} ({self.method})'


class PromoCode(models.Model):
    DISCOUNT_CHOICES = (
        ('percent', '% Процент'),
        ('fixed', '€ Фиксирана сума'),
    )

    code = models.CharField(max_length=32, unique=True)
    discount_type = models.CharField(max_length=12, choices=DISCOUNT_CHOICES, default='percent')
    discount_value = models.DecimalField(max_digits=6, decimal_places=2)
    is_active = models.BooleanField(default=True)
    max_uses = models.PositiveIntegerField(null=True, blank=True)
    used_count = models.PositiveIntegerField(default=0)
    valid_until = models.DateField(null=True, blank=True)
    created_at = models.DateTimeField(auto_now_add=True)

    class Meta:
        ordering = ['-created_at']

    def save(self, *args, **kwargs):
        self.code = (self.code or '').strip().upper()
        super().save(*args, **kwargs)

    def is_valid_today(self):
        if not self.is_active:
            return False
        if self.valid_until and timezone.localdate() > self.valid_until:
            return False
        if self.max_uses is not None and self.used_count >= self.max_uses:
            return False
        return True

    def has_user_used(self, user=None, email='', exclude_order_id=''):
        """Return True if this member/email already completed a paid order with this promo code."""
        qs = TrainingPayment.objects.filter(status='paid', promo_code__iexact=self.code)
        if exclude_order_id:
            qs = qs.exclude(order_id=exclude_order_id)
        target_email = ((getattr(user, 'email', '') if user else '') or email or '').strip()
        cond = Q()
        if user and getattr(user, 'is_authenticated', False):
            cond |= Q(user=user)
        if target_email:
            cond |= Q(payer_email__iexact=target_email)
        if not cond:
            return False
        return qs.filter(cond).exists()

    def calculate_amounts(self, base_amount):
        """Return (discount_eur, final_amount_eur) clamped safely."""
        base = Decimal(str(base_amount)).quantize(Decimal('0.01'))
        if self.discount_type == 'percent':
            pct = max(Decimal('0.00'), min(Decimal('100.00'), self.discount_value))
            discount = (base * pct / Decimal('100')).quantize(Decimal('0.01'))
        else:
            discount = max(Decimal('0.00'), self.discount_value).quantize(Decimal('0.01'))
        discount = min(discount, base)
        final_amount = (base - discount).quantize(Decimal('0.01'))
        return discount, final_amount

    def __str__(self):
        suffix = '%' if self.discount_type == 'percent' else ' €'
        return f'{self.code} (-{self.discount_value}{suffix})'


class NewsPost(models.Model):
    CATEGORY_CHOICES = (
        ('Мач', 'Мач'),
        ('Турнир', 'Турнир'),
        ('Школа', 'Школа'),
        ('Съобщение', 'Съобщение'),
    )

    title = models.CharField(max_length=180)
    category = models.CharField(max_length=40, choices=CATEGORY_CHOICES, default='Новина')
    summary = models.CharField(max_length=320, blank=True)
    body = models.TextField()
    image_bytes = models.BinaryField(null=True, blank=True)
    image_mime = models.CharField(max_length=40, blank=True)
    external_image_url = models.URLField(blank=True)
    is_published = models.BooleanField(default=True)
    author = models.ForeignKey(
        settings.AUTH_USER_MODEL,
        null=True,
        blank=True,
        on_delete=models.SET_NULL,
        related_name='news_posts',
    )
    created_at = models.DateTimeField(auto_now_add=True)
    updated_at = models.DateTimeField(auto_now=True)

    class Meta:
        ordering = ['-created_at']

    @property
    def has_uploaded_photo(self):
        if 'has_uploaded_image' in self.__dict__:
            return bool(self.has_uploaded_image)
        return bool(self.image_bytes)

    @property
    def has_image(self):
        return bool(self.has_uploaded_photo or self.external_image_url)

    @property
    def display_excerpt(self):
        if self.summary:
            return self.summary
        text = ' '.join((self.body or '').split())
        return (text[:180] + '…') if len(text) > 180 else text

    def __str__(self):
        return self.title


class Player(models.Model):
    POSITION_CHOICES = (
        ('Вратар', 'Вратар'),
        ('Защитник', 'Защитник'),
        ('Полузащитник', 'Полузащитник'),
        ('Нападател', 'Нападател'),
    )
    GROUP_CHOICES = (
        ('7-12', '7-12 г.'),
        ('13-16', '13-16 г.'),
    )

    full_name = models.CharField(max_length=120)
    jersey_number = models.PositiveSmallIntegerField(null=True, blank=True)
    position = models.CharField(max_length=40, choices=POSITION_CHOICES, default='Полузащитник')
    age_group = models.CharField(max_length=20, choices=GROUP_CHOICES, default='7-12')
    bio = models.CharField(max_length=240, blank=True)
    photo_bytes = models.BinaryField(null=True, blank=True)
    photo_mime = models.CharField(max_length=40, blank=True)
    external_image_url = models.URLField(blank=True)
    is_active = models.BooleanField(default=True)
    created_at = models.DateTimeField(auto_now_add=True)
    updated_at = models.DateTimeField(auto_now=True)

    class Meta:
        ordering = ['age_group', 'jersey_number', 'full_name']

    @property
    def has_uploaded_photo(self):
        if 'has_uploaded_image' in self.__dict__:
            return bool(self.has_uploaded_image)
        return bool(self.photo_bytes)

    @property
    def has_image(self):
        return bool(self.has_uploaded_photo or self.external_image_url)

    def __str__(self):
        num = f'#{self.jersey_number} ' if self.jersey_number is not None else ''
        return f'{num}{self.full_name} ({self.age_group})'
