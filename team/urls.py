from django.urls import path
from . import fixtures, portal, views

app_name = 'team'

urlpatterns = [
    # Basic Pages
    path('', views.home_view, name='home'),
    path('schedule/', views.schedule_view, name='schedule'),
    path('programa/', fixtures.fixtures_view, name='fixtures'),
    path('news/', views.news_list_view, name='news'),
    path('news/<int:pk>/', views.news_detail_view, name='news_detail'),
    path('news/<int:pk>/image/', views.news_image_view, name='news_image'),
    path('players/', views.players_list_view, name='players'),
    path('players/<int:pk>/image/', views.player_image_view, name='player_image'),
    path('coaches/', views.coaches_view, name='coaches'),
    path('contact/', views.contact_view, name='contact'),
    path('terms/', views.terms_view, name='terms'),
    path('privacy/', views.privacy_view, name='privacy'),
    path('cookies/', views.cookies_view, name='cookies'),

    # Login (admin-provisioned accounts only; no public registration), 2FA & Parent Portal
    path('login/', portal.login_view, name='login'),
    path('login/verify/', portal.verify_2fa_view, name='verify_2fa'),
    path('login/forgot/', portal.forgot_password_view, name='forgot_password'),
    path('login/forgot/verify/', portal.forgot_password_verify_view, name='forgot_password_verify'),
    path('login/forgot/check-code/', portal.forgot_password_check_code, name='forgot_password_check_code'),
    path('logout/', portal.logout_view, name='logout'),
    path('account/', portal.account_view, name='account'),
    path('account/verify/', portal.account_verify_view, name='account_verify'),

    # Monthly Training Checkout (myPOS)
    path('checkout/', portal.checkout_start_view, name='checkout_start'),
    path('checkout/success/', portal.checkout_success_view, name='checkout_success'),
    path('checkout/cancel/', portal.checkout_cancel_view, name='checkout_cancel'),
    path('checkout/mypos/notify/', portal.mypos_notify_view, name='mypos_notify'),
    path('checkout/<str:order_id>/receipt/', portal.checkout_receipt_view, name='checkout_receipt'),
    path('checkout/<str:order_id>/', portal.checkout_order_view, name='checkout_order'),

    # Public support chat & inbound email webhook
    path('support/inbound-email/', views.support_inbound_email, name='support_inbound_email'),
    path('support/api/start/', views.support_start, name='support_start'),
    path('support/api/thread/<uuid:public_id>/', views.support_thread, name='support_thread'),
    path('support/api/thread/<uuid:public_id>/message/', views.support_message, name='support_message'),
    path('support/api/thread/<uuid:public_id>/escalate/', views.support_escalate, name='support_escalate'),
    path('support/api/thread/<uuid:public_id>/close/', views.support_close, name='support_close'),

    # Staff-only support portal
    path('support/login/', views.support_login, name='support_login'),
    path('support/logout/', views.support_logout, name='support_logout'),
    path('support/', views.support_dashboard, name='support_dashboard'),
    path('support/access/', views.support_access_manage, name='support_access_manage'),
    path('support/ticket/<uuid:public_id>/', views.support_ticket_detail, name='support_ticket_detail'),

    # Custom Admin Panel & Staff Portal
    path('dashboard/', portal.admin_dashboard_view, name='staff_dashboard'),
    path('approvals/', views.approval_dashboard, name='approval_dashboard'),
    path('manage-roles/', views.manage_roles_view, name='manage_roles'),
]
