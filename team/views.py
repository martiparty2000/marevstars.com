import base64
import html
import json
import logging
import quopri
import re
import secrets
from email.utils import parseaddr
from django.conf import settings
from urllib import request as urlrequest, error as urlerror

from django.db.models import BooleanField, Case, Value, When
from django.db.utils import OperationalError
from django.http import Http404, HttpResponse, HttpResponseNotModified, JsonResponse
from django.shortcuts import render, redirect, get_object_or_404
from django.contrib import messages
from django.contrib.auth import authenticate, login, logout
from django.contrib.auth.decorators import user_passes_test
from django.contrib.admin.views.decorators import staff_member_required
from django.core.management import call_command
from django.views.decorators.csrf import csrf_exempt
from django.views.decorators.http import require_GET, require_POST

from .emails import (
    _render_club_email_html,
    send_club_email,
    send_support_already_closed_email,
    send_support_auto_received_email,
    send_support_closed_email,
    send_support_staff_reply_email,
)
from .fixtures import get_fixtures_data
from .models import NewsPost, Player, SupportMessage, SupportTicket, UserProfile

logger = logging.getLogger(__name__)

# --- Helper Functions ---
def is_admin_or_head_coach(user):
    # Allow owner and head coach accounts to access management pages
    return user.is_authenticated and (user.role == 'owner' or user.role == 'head_coach')


def is_support_staff(user):
    return user.is_authenticated and user.is_staff


def is_support_owner(user):
    return user.is_authenticated and (user.is_superuser or user.role == 'owner')


def _support_title(text):
    message = text.lower()
    cleaned = ' '.join(text.split()).strip(' .!?')
    if any(word in message for word in ('здрасти', 'здравей', 'хей', 'hello', 'hi ')):
        return 'Нов разговор'
    return (cleaned[:54] + '…') if len(cleaned) > 55 else cleaned

COACHES = [
    {
        'name': 'Тодор Марев',
        'name_en': 'Todor Marev',
        'role': 'Старши треньор',
        'role_en': 'Senior Coach',
        'highlight': '530 мача за ПФК „Черно море“ · №1 в историята на клуба',
        'highlight_en': '530 appearances for Cherno More · Club all-time record',
        'tags': ['530 мача за „Черно море“', '16 мача за България „А“', '3× Футболист на Варна'],
        'tags_en': ['530 Cherno More apps', '16 Bulgaria senior caps', '3× Varna Player of the Year'],
        'summary': 'Бивш защитник и дългогодишен капитан на „Черно море“, с богат опит в клубната школа и женския футбол.',
        'summary_en': 'Former defender and long-serving Cherno More player, with deep experience in youth development and women’s football.',
        'bio': (
            'Тодор Бойчев Марев е легендарен български футболист и защитник, рекордьор по участия за ПФК „Черно море“ (Варна) в А група с 422 мача. '
            'Роден е през 1953 г. и преминава през всички формации на „моряците“, като дебютира за мъжкия отбор през 1972 г. '
            'Изиграва общо 530 официални срещи за клуба, което е национален рекорд за мачове с един екип. '
            'В националния отбор на България записва 16 участия за „А“ тима и 36 за юношеските и младежки формации. '
            'Носител е на наградата „Футболист на Варна“ в три поредни сезона (1976, 1977, 1978). '
            'След края на състезателната си кариера се отдава на треньорска дейност в школата на „Черно море“ и успешно води дамския отбор „Грандхотел Варна“ до две шампионски титли.'
        ),
        'bio_en': (
            'Todor Boychev Marev is a legendary Bulgarian footballer and defender who holds Cherno More Varna’s top-flight appearance record with 422 matches. '
            'Born in 1953, he progressed through every youth level of the club before making his senior debut in 1972. '
            'He played 530 official matches for Cherno More in total - a national record for appearances with a single club. '
            'He earned 16 senior caps for Bulgaria and 36 for the youth national sides, and won Footballer of Varna in three consecutive seasons (1976, 1977, 1978). '
            'After retiring, he coached in Cherno More’s academy and led Grand Hotel Varna’s women’s team to two league titles.'
        ),
        'image': 'todor.png',
    },
    {
        'name': 'Благовест Марев',
        'name_en': 'Blagovest Marev',
        'role': 'Главен треньор',
        'role_en': 'Head Coach',
        'highlight': 'Шампион на Малта и национал по футзал · Юноша на „Черно море“',
        'highlight_en': 'Maltese champion & Bulgaria futsal international',
        'tags': ['Шампион на Малта', 'Национал по футзал', 'Юноша на „Черно море“'],
        'tags_en': ['Maltese Champion', 'Bulgaria Futsal Int.', 'Cherno More Academy'],
        'summary': 'Юноша на „Черно море“ с дългогодишна кариера във футбола и футзала в България и чужбина.',
        'summary_en': 'Cherno More academy graduate with an accomplished career in football and futsal in Bulgaria and abroad.',
        'bio': (
            'Благовест Тодоров Марев е роден на 21 април 1983 г. в град Варна. Юноша е на ПФК „Черно море“ (Варна), след което преминава през клубовете „Добруджа“ и „Калиакра“. '
            'От 2007 до 2009 г. е част от един от водещите български отбори по футзал - МФК „Варна“. '
            'През 2009–2010 г. се състезава за хърватския „Битумина“, а след завръщането си в България играе последователно за „Гранд Про“, МФК „Варна“ и „Одесос Хидроремонт“. '
            'През 2013 г. преминава в малтийския „Хибърниънс“, с който става шампион на Малта. С него са свързани и едни от най-големите успехи на националния ни отбор по футзал.'
        ),
        'bio_en': (
            'Blagovest Todorov Marev was born on 21 April 1983 in Varna. A Cherno More academy graduate, he later played for Dobrudzha and Kaliakra. '
            'From 2007 to 2009 he was part of MFC Varna, one of Bulgaria’s leading futsal sides. '
            'In 2009–2010 he played for Bitumina in Croatia before returning to Bulgaria to represent Grand Pro, MFC Varna and Odessos Hidroremont. '
            'In 2013 he joined Hibernians in Malta, winning the Maltese championship, and played a key part in the Bulgarian national futsal team’s strongest era.'
        ),
        'image': 'marev.png',
    },
    {
        'name': 'Йордан Радев',
        'name_en': 'Yordan Radev',
        'role': 'Треньор',
        'role_en': 'Coach',
        'highlight': 'Шампион на България U19 и капитан на „Черно море“ (2018)',
        'highlight_en': 'Bulgarian U19 Champion & Cherno More Captain (2018)',
        'tags': ['Шампион U19 с „Черно море“', '„Добруджа“ и „Спартак“ (Пл)', '„Черноморец“ (Балчик)'],
        'tags_en': ['Cherno More U19 Champion', 'Dobrudzha & Spartak Pleven', 'Chernomorets Balchik'],
        'summary': 'Централен защитник, юноша и шампион на България с „Черно море“ U19, с опит във Втора и Трета лига.',
        'summary_en': 'Central defender, Cherno More U19 national champion, with senior experience in Bulgaria’s Second and Third Leagues.',
        'bio': (
            'Йордан Ангелов Радев е роден на 14 юни 2000 г. във Варна и играе като централен защитник. '
            'Юноша е на ПФК „Черно море“ (Варна) и като капитан извежда отбора до 19 години до шампионската титла на България през 2018 г. '
            'В мъжкия футбол играе под наем за „Спартак“ (Плевен) и „Добруджа“ (Добрич), '
            'а след това се утвърждава като основен защитник на ФК „Черноморец“ (Балчик) във Втора и Трета лига.'
        ),
        'bio_en': (
            'Yordan Angelov Radev was born on 14 June 2000 in Varna and plays as a central defender. '
            'A product of Cherno More Varna’s academy, he captained the club’s U19 side to the Bulgarian national championship title in 2018. '
            'At senior level he gained experience on loan at Spartak Pleven and Dobrudzha Dobrich before becoming a key defensive regular for FC Chernomorets Balchik in Bulgaria’s Second and Third Leagues.'
        ),
        'image': 'radev.png',
    },
]


def _news_summary_queryset():
    return NewsPost.objects.defer('image_bytes').annotate(
        has_uploaded_image=Case(
            When(image_bytes__isnull=False, then=Value(True)),
            default=Value(False),
            output_field=BooleanField(),
        )
    )


def _player_summary_queryset():
    return Player.objects.defer('photo_bytes').annotate(
        has_uploaded_image=Case(
            When(photo_bytes__isnull=False, then=Value(True)),
            default=Value(False),
            output_field=BooleanField(),
        )
    )


# --- Public Views ---
def home_view(request):
    fixtures_data = get_fixtures_data()
    home_matches = fixtures_data['upcoming_matches'][:4] or fixtures_data['past_matches'][:4]
    try:
        home_news = list(_news_summary_queryset().filter(is_published=True)[:3])
    except OperationalError:
        home_news = []
    return render(request, 'home.html', {
        'coaches': COACHES,
        'home_matches': home_matches,
        'has_upcoming_matches': bool(fixtures_data['upcoming_matches']),
        'home_news': home_news,
    })

def news_list_view(request):
    selected_cat = (request.GET.get('category') or '').strip()
    valid_cats = [c[0] for c in NewsPost.CATEGORY_CHOICES]
    qs = _news_summary_queryset().filter(is_published=True)
    if selected_cat in valid_cats:
        qs = qs.filter(category=selected_cat)
    else:
        selected_cat = ''
    posts = list(qs)
    featured = posts[0] if posts else None
    rest_posts = posts[1:] if len(posts) > 1 else []
    return render(request, 'news.html', {
        'featured_post': featured,
        'news_posts': rest_posts,
        'categories': valid_cats,
        'selected_cat': selected_cat,
    })

def news_detail_view(request, pk):
    post = get_object_or_404(_news_summary_queryset().select_related('author'), pk=pk)
    can_preview = request.user.is_authenticated and (
        request.user.is_superuser or getattr(request.user, 'role', '') in {'owner', 'head_coach', 'coach'}
    )
    if not post.is_published and not can_preview:
        raise Http404
    related_posts = list(_news_summary_queryset().filter(is_published=True).exclude(pk=post.pk)[:3])
    return render(request, 'news_detail.html', {
        'post': post,
        'related_posts': related_posts,
    })

def news_image_view(request, pk):
    post = get_object_or_404(NewsPost, pk=pk)
    can_preview = request.user.is_authenticated and (
        request.user.is_superuser or getattr(request.user, 'role', '') in {'owner', 'head_coach', 'coach'}
    )
    if not post.image_bytes or (not post.is_published and not can_preview):
        raise Http404
    ts = int(post.updated_at.timestamp()) if post.updated_at else 0
    etag = f'"news-img-{post.pk}-{ts}-{len(post.image_bytes)}"'
    if request.META.get('HTTP_IF_NONE_MATCH') == etag:
        resp = HttpResponseNotModified()
        resp['ETag'] = etag
        resp['Cache-Control'] = 'public, max-age=86400, stale-while-revalidate=604800'
        return resp
    resp = HttpResponse(bytes(post.image_bytes), content_type=post.image_mime or 'image/jpeg')
    resp['ETag'] = etag
    resp['Cache-Control'] = 'public, max-age=86400, stale-while-revalidate=604800'
    return resp

def schedule_view(request):
    return render(request, 'schedule.html')

def contact_view(request):
    return render(request, 'contact.html')

def coaches_view(request):
    return render(request, 'coaches.html', {'coaches': COACHES})


def players_list_view(request):
    selected_group = (request.GET.get('group') or '').strip()
    valid_groups = [g[0] for g in Player.GROUP_CHOICES]
    qs = _player_summary_queryset().filter(is_active=True)
    if selected_group in valid_groups:
        qs = qs.filter(age_group=selected_group)
    else:
        selected_group = ''
    players = list(qs)
    return render(request, 'players.html', {
        'players': players,
        'groups': Player.GROUP_CHOICES,
        'selected_group': selected_group,
    })


def player_image_view(request, pk):
    player = get_object_or_404(Player, pk=pk)
    can_preview = request.user.is_authenticated and (
        request.user.is_superuser or getattr(request.user, 'role', '') in {'owner', 'head_coach', 'coach'}
    )
    if not player.photo_bytes or (not player.is_active and not can_preview):
        raise Http404
    ts = int(player.updated_at.timestamp()) if player.updated_at else 0
    etag = f'"player-img-{player.pk}-{ts}-{len(player.photo_bytes)}"'
    if request.META.get('HTTP_IF_NONE_MATCH') == etag:
        resp = HttpResponseNotModified()
        resp['ETag'] = etag
        resp['Cache-Control'] = 'public, max-age=86400, stale-while-revalidate=604800'
        return resp
    resp = HttpResponse(bytes(player.photo_bytes), content_type=player.photo_mime or 'image/jpeg')
    resp['ETag'] = etag
    resp['Cache-Control'] = 'public, max-age=86400, stale-while-revalidate=604800'
    return resp

def terms_view(request):
    return render(request, 'terms.html')

def privacy_view(request):
    return render(request, 'privacy.html')

def cookies_view(request):
    return render(request, 'cookies.html')


def _is_english(text):
    """Use one response language only: Cyrillic means Bulgarian, Latin means English."""
    cleaned = text.strip()
    if re.search(r'[А-Яа-яЁё]', cleaned):
        return False
    return bool(re.search(r'[A-Za-z]', cleaned))


def _support_reply(text):
    """Answer common questions using verified information published on this site."""
    message = text.lower()
    english = _is_english(text)

    goalkeeper_words = ('вратар', 'вратарск', 'goalkeeper', 'goalie', 'keeper')
    individual_words = ('индивидуал', 'лична тренировка', 'private training', 'individual')
    schedule_words = ('график', 'час', 'кога', 'ден', 'schedule', 'time', 'when')
    location_words = ('адрес', 'къде', 'терен', 'локация', 'where', 'location', 'address')
    age_words = ('възраст', 'години', 'група', 'дете', 'age', 'years old', 'group')
    coach_words = ('треньор', 'марев', 'радев', 'coach', 'todor', 'blagovest', 'yordan')
    joining_words = ('запис', 'запиша', 'такса', 'цена', 'плащ', 'join', 'register', 'sign up', 'membership', 'fees', 'price')
    fee_words = ('такса', 'цена', 'колко струва', 'fees', 'price', 'cost')
    payment_words = ('как се плаща', 'плащане', 'карта', 'онлайн', 'в брой', 'mypos', 'промо', 'разписк', 'cash', 'card', 'online', 'how to pay', 'payment', 'promo', 'receipt')
    free_first_words = ('безплат', 'първата тренировка', 'пробна тренировка', 'free', 'first training', 'trial')
    equipment_words = ('какво да нося', 'какво носи', 'екипировка', 'калци', 'ръкавици', 'облекло', 'what to bring', 'equipment', 'gear')
    experience_words = ('предишен опит', 'футболен опит', 'начинаещ', 'няма опит', 'experience', 'beginner')
    holiday_words = ('ваканци', 'празниц', 'holiday', 'vacation', 'school break')
    joining_late_words = ('по средата', 'средата на сезона', 'средата на месеца', 'късно', 'mid-season', 'mid season', 'join later')
    capacity_words = ('места', 'лимит', 'свободни места', 'capacity', 'spots', 'places available')
    championship_words = ('първенств', 'мач', 'програма', 'съперник', 'резултат', 'championship', 'match', 'fixture', 'game', 'result')
    news_words = ('новин', 'стат', 'снимк', 'турнир', 'news', 'photo', 'tournament')

    if any(word in message for word in goalkeeper_words):
        return (
            'Goalkeeper work is built right into both age groups (7-12 and 13-16). If you want extra 1-on-1 goalkeeper focus, call Coach Blagovest Marev on 089 917 3417 to arrange it.'
            if english else
            'Вратарската подготовка е включена в двете групи (7-12 и 13-16 г.). Ако търсите и допълнителна индивидуална работа за вратар, звъннете на Благовест Марев на 089 917 3417.'
        )

    if any(word in message for word in payment_words):
        return (
            'The monthly fee is 65 EUR - paid in cash at the pitch for now.'
            if english else
            'Засега месечната такса е 65 € и се заплаща в брой на терена.'
        )

    if any(word in message for word in equipment_words):
        return (
            'For the first session, please bring sportswear, football socks and water. Goalkeepers should also bring goalkeeper gloves.'
            if english else
            'За първата тренировка носете спортно облекло, калци и вода. Ако детето е вратар, носете и вратарски ръкавици.'
        )

    if any(word in message for word in experience_words):
        return (
            'No previous football experience is required. The important thing is that the child wants to train and develop.'
            if english else
            'Не е нужен предишен футболен опит. Важно е детето да има желание да тренира и да се развива.'
        )

    if any(word in message for word in holiday_words):
        return (
            'The schedule can change during holidays and school breaks. Some sessions take place, while parents are informed in advance about others.'
            if english else
            'Графикът може да се променя през ваканциите и празниците. Някои тренировки се провеждат, а за други родителите се информират предварително.'
        )

    if any(word in message for word in joining_late_words):
        return (
            'Yes, children can join during the month or season. Contact us so we can arrange a suitable group and first session.'
            if english else
            'Да, детето може да се присъедини по средата на месеца или сезона. Свържете се с нас, за да уточним подходяща група и първа тренировка.'
        )

    if any(word in message for word in capacity_words):
        return (
            'There is currently no fixed limit on places in the groups.'
            if english else
            'Към момента няма фиксиран лимит на местата в групите.'
        )

    if any(word in message for word in fee_words):
        return (
            'The monthly fee is 65 euros.'
            if english else
            'Месечната такса е 65 евро.'
        )

    if any(word in message for word in free_first_words):
        return (
            'Yes - the first training session is free.'
            if english else
            'Да - първата тренировка е безплатна.'
        )

    if any(word in message for word in individual_words):
        return (
            'Individual training is available on ul. “Fernando Magellan”. The day and time are arranged individually. '
            'Please call 089 917 3417 or connect with a consultant here to arrange it.'
            if english else
            'Индивидуалните тренировки са на ул. „Фернандо Магелан“, като денят и часът се уговарят индивидуално. '
            'Можете да се обадите на 089 917 3417 или да се свържете с консултант тук, за да уточните удобен час.'
        )

    if any(word in message for word in schedule_words):
        return (
            'The 7-12 group trains Monday, Wednesday and Thursday, 18:00-19:00. '
            'The 13-16 group trains Monday, Wednesday and Friday, 20:00-21:00.'
            if english else
            'Групата за 7-12 г. тренира в понеделник, сряда и четвъртък от 18:00 до 19:00. '
            'За 13-16 г. тренировките са в понеделник, сряда и петък от 20:00 до 21:00.'
        )

    if any(word in message for word in location_words):
        return (
            'Group training takes place at Sportna ploshtadka “Studentska”, football pitch “Zhechka Karamfilova”. '
            'Individual training is held on ul. “Fernando Magellan”.'
            if english else
            'Груповите тренировки са на Спортна площадка „Студентска“ - футболно игрище „Жечка Карамфилова“. '
            'Индивидуалните тренировки са на ул. „Фернандо Магелан“.'
        )

    if any(word in message for word in age_words):
        return (
            'We work with children and teenagers from 7 to 16 years old: 7-12 and 13-16. '
            'Tell me the child’s age and I can point you to the right group.'
            if english else
            'Работим с деца и младежи от 7 до 16 години - група 7-12 и група 13-16 години. '
            'Кажете ми на колко е детето и ще ви насоча към правилната група.'
        )

    if any(word in message for word in coach_words):
        return (
            'The coaching team includes Todor Marev (Senior Coach), Blagovest Marev (Head Coach) and Yordan Radev (Coach). '
            'You can read their football biographies in the Coaches section.'
            if english else
            'Треньорският екип е Тодор Марев - старши треньор, Благовест Марев - главен треньор, и Йордан Радев - треньор. '
            'Повече за футболната им биография има в секция „Треньори“.'
        )

    if any(word in message for word in championship_words):
        return (
            'All U15 Zonal Championship results and upcoming fixtures are listed on the Championship (/programa/) page and previewed right on our homepage.'
            if english else
            'Всички резултати и програмата на отбора U15 са публикувани в страницата „Първенство“ (/programa/), както и в лентата на началната страница.'
        )

    if any(word in message for word in news_words):
        return (
            'Match recaps, tournament photos, and club announcements live in the Club News (/news/) section - updated straight by our coaching staff.'
            if english else
            'Актуални репортажи, снимки от турнири и новини от школата качваме редовно в секция „Новини“ (/news/).'
        )

    if any(word in message for word in joining_words):
        return (
            'To sign up your child or ask about fees and portal access, call Coach Blagovest Marev on 089 917 3417, email support@marevstars.com, or click “Connect me with a consultant” below.'
            if english else
            'За записване, достъп до портала или въпрос по таксите, звъннете на Благовест Марев (089 917 3417), пишете на support@marevstars.com или натиснете „Свържи ме с консултант“ отдолу.'
        )

    if any(word in message for word in ('здрасти', 'здравей', 'хей', 'hello', 'hi')):
        return (
            'Hey there! Ask me about age groups, training times, free trial sessions, cash payments, U15 results, or club news - happy to help.'
            if english else
            'Здравейте! Питайте свободно за възрастовите групи, графика, безплатната пробна тренировка, таксата в брой, резултатите на U15 или новините на клуба.'
        )

    return (
        'I can help right away with training schedules, age groups (7-16), free first sessions, fees (65 € in cash for now), U15 matches, or club news - what would you like to check?'
        if english else
        'Мога да отговоря веднага за графика, групите (7-16 г.), безплатната първа тренировка, таксата (65 € в брой), мачовете на U15 или новините - какво да проверим?'
    )


def _support_requires_consultant(text):
    """Return True only when the site does not contain a reliable answer."""
    message = text.lower()
    goalkeeper_words = ('вратар', 'вратарск', 'goalkeeper', 'goalie', 'keeper')
    asks_for_person = ('кой', 'коя', 'кои', 'who', 'name', 'име')

    # The site confirms goalkeeper training, but does not name a goalkeeper coach.
    if any(word in message for word in goalkeeper_words) and any(word in message for word in asks_for_person):
        return True

    known_topics = (
        'вратар', 'вратарск', 'goalkeeper', 'goalie', 'keeper',
        'индивидуал', 'лична тренировка', 'private training', 'individual',
        'график', 'час', 'кога', 'ден', 'schedule', 'time', 'when',
        'адрес', 'къде', 'терен', 'локация', 'where', 'location', 'address',
        'възраст', 'години', 'група', 'дете', 'age', 'years old', 'group',
        'треньор', 'марев', 'радев', 'coach', 'todor', 'blagovest', 'yordan',
        'запис', 'запиша', 'такса', 'цена', 'плащ', 'карта', 'онлайн', 'промо', 'разписк', 'join', 'register', 'sign up', 'membership', 'fees', 'price', 'card', 'online', 'promo', 'receipt',
        'безплат', 'първата тренировка', 'пробна тренировка', 'free', 'first training', 'trial',
        'как се плаща', 'плащане', 'в брой', 'cash', 'how to pay', 'payment method',
        'какво да нося', 'какво носи', 'екипировка', 'калци', 'ръкавици', 'облекло', 'what to bring', 'equipment', 'gear',
        'предишен опит', 'футболен опит', 'начинаещ', 'няма опит', 'experience', 'beginner',
        'ваканци', 'празниц', 'holiday', 'vacation', 'school break',
        'по средата', 'средата на сезона', 'средата на месеца', 'късно', 'mid-season', 'mid season', 'join later',
        'места', 'лимит', 'свободни места', 'capacity', 'spots', 'places available',
        'първенств', 'мач', 'съперник', 'резултат', 'championship', 'match', 'fixture', 'game', 'result',
        'новин', 'стат', 'снимк', 'турнир', 'news', 'photo', 'tournament',
        'здрасти', 'здравей', 'хей', 'hello', 'hi',
    )
    return not any(word in message for word in known_topics)


def _consultant_notice(text):
    return (
        'A coach or club administrator can give you the exact answer on this. Would you like me to connect you with a consultant here, or feel free to call 089 917 3417?'
        if _is_english(text) else
        'Този въпрос е най-добре да го уточним директно с треньор или администратор от клуба. Искате ли да прехвърля разговора към консултант тук, или да звъннете на 089 917 3417?'
    )


def _is_consultant_confirmation(text):
    message = ' '.join(text.lower().split()).strip(' .!?')
    confirmations = (
        'да', 'да моля', 'да, моля', 'искам консултант', 'искам да говоря с консултант',
        'може ли консултант', 'може ли да говоря с консултант', 'може ли да ме свържете с консултант',
        'свържи ме с консултант', 'насочи ме към консултант',
        'yes', 'yes please', 'can i speak to a consultant', 'i want a consultant', 'connect me with a consultant',
    )
    return message in confirmations


def _consultant_escalation_notice(text):
    return (
        'Your request is with our club team now - they will reply right here soon (or call 089 917 3417 if urgent).'
        if _is_english(text) else
        'Запитването е прехвърлено към нашия екип - скоро ще получите отговор тук (а при спешен въпрос звъннете на 089 917 3417).'
    )


def _last_bot_offered_consultant(ticket):
    last_bot = ticket.messages.filter(author_type='bot').order_by('-created_at').first()
    return bool(last_bot and (
        'консултант' in last_bot.text.lower()
        or 'consultant' in last_bot.text.lower()
    ))


def _notify_support_staff(ticket):
    """Notify active Support consultants (or club support email) via Resend/SMTP or Brevo."""
    consultants = list(
        UserProfile.objects.filter(is_staff=True)
        .exclude(email='')
        .values_list('full_name', 'email')
        .distinct()
    )
    fallback_email = (getattr(settings, 'SUPPORT_NOTIFICATION_EMAIL', '') or '').strip()
    if not consultants and fallback_email:
        consultants = [('Екип на ФК Марев Старс', fallback_email)]

    if not consultants:
        detail = 'Липсва активен имейл за известия (SUPPORT_NOTIFICATION_EMAIL или служебен профил).'
        print(f'[support-email] SKIPPED for ticket #{ticket.pk}: {detail}', flush=True)
        return {'sent': False, 'detail': detail}

    base_url = (getattr(settings, 'SITE_BASE_URL', '') or 'https://marevstars.com').rstrip('/')
    ticket_url = f'{base_url}/support/ticket/{ticket.public_id}/'
    latest_visitor_message = (
        ticket.messages.filter(author_type='visitor').order_by('-created_at').first()
    )
    request_text = latest_visitor_message.text if latest_visitor_message else 'Няма допълнително съобщение.'
    received_at = ticket.created_at.strftime('%d.%m.%Y · %H:%M')

    subject = f'[Marev Stars Support] Билет #{ticket.pk} чака отговор'
    sent_count = 0
    failed_recipients = []
    for full_name, recipient in consultants:
        greeting_name = full_name.strip() or 'колега'
        text_content = (
            f'Здравейте, {greeting_name},\n\n'
            'Има ново запитване от сайта, което чака отговор от консултант.\n\n'
            f'Номер на билет: #{ticket.pk}\n'
            f'Тема: {ticket.title}\n'
            f'Получено: {received_at}\n\n'
            'Последно съобщение:\n'
            f'{request_text}\n\n'
            f'Отворете билета и отговорете: {ticket_url}\n\n'
            'Изпратено от ФК Марев Старс Support.'
        )
        html_content = _render_club_email_html(
            base_url=base_url,
            eyebrow=f'SUPPORT БИЛЕТ #{ticket.pk}',
            title='Ново запитване чака отговор',
            greeting=f'Здравейте, {greeting_name},',
            intro='Посетител в сайта поиска да се свърже с консултант:',
            highlight_html=(
                '<p style="margin:12px 0;font-size:14px;font-weight:700;color:#000000;">'
                f'{html.escape(request_text)}</p>'
            ),
            details=[
                ('Номер на билет', f'#{ticket.pk}'),
                ('Тема', ticket.title),
                ('Получено', received_at),
            ],
            cta_label='Отвори билета и отговори →',
            cta_url=ticket_url,
            footer_note='След като отговорите в портала, посетителят ще види отговора директно в чата.',
        )
        delivery = send_club_email(
            recipient,
            subject,
            text_content,
            html_content,
            dev_tag='SUPPORT-ALERT',
        )
        if delivery.get('sent'):
            sent_count += 1
        else:
            failed_recipients.append(recipient)

    if sent_count:
        return {'sent': True, 'sent_count': sent_count, 'failed_recipients': failed_recipients}
    return {
        'sent': False,
        'detail': 'Известието до консултантите не беше изпратено (проверете имейл настройките).',
    }


def _messages_data(ticket):
    return [
        {
            'author': item.author_type,
            'text': item.text,
            'created_at': item.created_at.strftime('%d.%m · %H:%M'),
        }
        for item in ticket.messages.all()
    ]


def _read_json(request):
    try:
        return json.loads(request.body.decode('utf-8'))
    except (json.JSONDecodeError, UnicodeDecodeError):
        return {}


def _clean_inbound_email_text(raw_text):
    """Decode leftover quoted-printable/base64 fragments and strip Gmail quote blocks."""
    text = str(raw_text or '').replace('\r\n', '\n').strip()
    if not text:
        return '(Пратено без текст)'

    if re.search(r'=(?:[0-9A-F]{2})', text):
        try:
            decoded_qp = quopri.decodestring(text.encode('latin-1', errors='ignore')).decode('utf-8', errors='replace').strip()
            if decoded_qp:
                text = decoded_qp
        except Exception:
            pass

    compact_b64 = re.sub(r'\s+', '', text)
    if (
        len(compact_b64) >= 16
        and len(compact_b64) % 4 == 0
        and re.fullmatch(r'[A-Za-z0-9+/]+={0,2}', compact_b64)
        and ' ' not in text
    ):
        try:
            decoded_b64 = base64.b64decode(compact_b64, validate=True).decode('utf-8', errors='strict').strip()
            if decoded_b64 and any(ch.isalpha() for ch in decoded_b64):
                text = decoded_b64
        except Exception:
            pass

    quote_patterns = (
        r'\n(?:On\s+.+?\s+wrote:|На\s+.+?\s+написа:)\s*\n[\s\S]*$',
        r'\n-{2,}\s*(?:Forwarded message|Original Message|Препратено съобщение)\s*-{2,}[\s\S]*$',
    )
    for pat in quote_patterns:
        stripped = re.sub(pat, '', text, flags=re.IGNORECASE).strip()
        if stripped:
            text = stripped

    lines = text.splitlines()
    while lines and lines[-1].lstrip().startswith('>'):
        lines.pop()
    cleaned = '\n'.join(lines).strip()
    return (cleaned or text)[:2000]


@csrf_exempt
@require_POST
def support_inbound_email(request):
    """Receive forwarded emails from Cloudflare Email Worker, create/update ticket, and send branded auto-replies."""
    expected = (getattr(settings, 'SUPPORT_WEBHOOK_SECRET', '') or '').strip()
    provided = (request.headers.get('X-Support-Webhook-Secret') or '').strip()
    if not expected or not secrets.compare_digest(provided, expected):
        return JsonResponse({'ok': False, 'error': 'Unauthorized'}, status=401)

    data = _read_json(request)
    _, clean_email = parseaddr(str(data.get('from_email') or ''))
    clean_email = clean_email.strip().lower()
    if not clean_email or '@' not in clean_email or clean_email.endswith('@marevstars.com'):
        return JsonResponse({'ok': False, 'error': 'Invalid sender'}, status=400)

    subject = str(data.get('subject') or 'Ново запитване').strip()[:255]
    text = _clean_inbound_email_text(data.get('text') or '')
    message_id = str(data.get('message_id') or '').strip()[:255]
    ref_blob = f"{data.get('in_reply_to') or ''} {data.get('references') or ''}"
    ref_ids = [m.strip() for m in re.findall(r'<[^>\s]+>', ref_blob) if m.strip()]

    existing = None
    match = re.search(r'\[#(\d+)\]', subject)
    if match:
        existing = SupportTicket.objects.filter(pk=int(match.group(1))).first()
    if existing is None and ref_ids:
        existing = (
            SupportTicket.objects.filter(email_message_id__in=ref_ids)
            .order_by('-updated_at')
            .first()
        )

    if existing is not None:
        if existing.status == 'archived':
            if not existing.sender_email:
                existing.sender_email = clean_email
                existing.save(update_fields=['sender_email'])
            send_support_already_closed_email(existing)
            return JsonResponse({'ok': True, 'ticket_id': existing.pk, 'action': 'already_closed_autoreply'})
        SupportMessage.objects.create(ticket=existing, author_type='visitor', text=text)
        existing.status = 'active'
        if message_id:
            existing.email_message_id = message_id
        if not existing.sender_email:
            existing.sender_email = clean_email
        existing.save(update_fields=['status', 'email_message_id', 'sender_email', 'updated_at'])
        return JsonResponse({'ok': True, 'ticket_id': existing.pk, 'action': 'appended'})

    title_clean = re.sub(r'^(re|fw|fwd):\s*', '', subject, flags=re.IGNORECASE).strip()[:115] or _support_title(text)
    ticket = SupportTicket.objects.create(
        title=title_clean,
        sender_email=clean_email,
        email_subject=subject,
        email_message_id=message_id,
        status='active',
        escalated=True,
    )
    SupportMessage.objects.create(ticket=ticket, author_type='visitor', text=text)
    delivery = send_support_auto_received_email(ticket)
    SupportMessage.objects.create(
        ticket=ticket,
        author_type='bot',
        text='Изпратен е автоматичен имейл отговор за потвърждение (support@marevstars.com).',
    )
    return JsonResponse({
        'ok': True,
        'ticket_id': ticket.pk,
        'action': 'created_with_autoreply',
        'autoreply_sent': bool(delivery.get('sent')),
    })


@require_POST
def support_start(request):
    data = _read_json(request)
    text = str(data.get('text', '')).strip()
    if not text or len(text) > 2000:
        return JsonResponse({'error': 'Напишете съобщение до 2000 символа.'}, status=400)
    ticket = SupportTicket.objects.create(title=_support_title(text))
    SupportMessage.objects.create(ticket=ticket, author_type='visitor', text=text)
    needs_consultant = _support_requires_consultant(text)
    SupportMessage.objects.create(
        ticket=ticket,
        author_type='bot',
        text=_consultant_notice(text) if needs_consultant else _support_reply(text),
    )
    return JsonResponse({'ticket': str(ticket.public_id), 'number': ticket.pk, 'title': ticket.title, 'status': ticket.status, 'escalated': ticket.escalated, 'messages': _messages_data(ticket)})


@require_GET
def support_thread(request, public_id):
    ticket = get_object_or_404(SupportTicket.objects.prefetch_related('messages'), public_id=public_id)
    if ticket.title in ('Ново запитване', 'Общо запитване'):
        first = ticket.messages.filter(author_type='visitor').first()
        if first:
            ticket.title = _support_title(first.text)
            ticket.save(update_fields=['title', 'updated_at'])
    return JsonResponse({'ticket': str(ticket.public_id), 'number': ticket.pk, 'title': ticket.title, 'status': ticket.status, 'escalated': ticket.escalated, 'messages': _messages_data(ticket)})


@require_POST
def support_message(request, public_id):
    ticket = get_object_or_404(SupportTicket.objects.prefetch_related('messages'), public_id=public_id)
    if ticket.status == 'archived':
        return JsonResponse({'error': 'Този разговор е затворен. Отворете нов чат, ако имате друг въпрос.'}, status=403)
    data = _read_json(request)
    text = str(data.get('text', '')).strip()
    if not text or len(text) > 2000:
        return JsonResponse({'error': 'Напишете съобщение до 2000 символа.'}, status=400)
    had_consultant_offer = _last_bot_offered_consultant(ticket)
    SupportMessage.objects.create(ticket=ticket, author_type='visitor', text=text)
    if not ticket.escalated:
        if had_consultant_offer and _is_consultant_confirmation(text):
            ticket.escalated = True
            ticket.save(update_fields=['escalated', 'updated_at'])
            SupportMessage.objects.create(
                ticket=ticket,
                author_type='bot',
                text=_consultant_escalation_notice(text),
            )
            notification = _notify_support_staff(ticket)
        else:
            needs_consultant = _support_requires_consultant(text)
            SupportMessage.objects.create(
                ticket=ticket,
                author_type='bot',
                text=_consultant_notice(text) if needs_consultant else _support_reply(text),
            )
    ticket.refresh_from_db()
    return JsonResponse({'ticket': str(ticket.public_id), 'number': ticket.pk, 'status': ticket.status, 'escalated': ticket.escalated, 'messages': _messages_data(ticket), 'notification': locals().get('notification')})


@require_POST
def support_escalate(request, public_id):
    ticket = get_object_or_404(SupportTicket, public_id=public_id)
    if ticket.status == 'archived':
        return JsonResponse({'error': 'Този разговор е затворен. Отворете нов чат, ако имате нужда от помощ.'}, status=403)
    if ticket.escalated:
        return JsonResponse({'ticket': str(ticket.public_id), 'number': ticket.pk, 'status': ticket.status, 'messages': _messages_data(ticket), 'escalated': True})
    ticket.escalated = True
    ticket.save()
    last_message = ticket.messages.filter(author_type='visitor').last()
    SupportMessage.objects.create(
        ticket=ticket,
        author_type='bot',
        text=_consultant_escalation_notice(last_message.text if last_message else ''),
    )
    notification = _notify_support_staff(ticket)
    return JsonResponse({'ticket': str(ticket.public_id), 'number': ticket.pk, 'status': ticket.status, 'messages': _messages_data(ticket), 'escalated': True, 'notification': notification})

@require_POST
def support_close(request, public_id):
    ticket = get_object_or_404(SupportTicket, public_id=public_id)
    if ticket.status == 'archived':
        return JsonResponse({'ticket': str(ticket.public_id), 'number': ticket.pk, 'status': ticket.status, 'escalated': ticket.escalated, 'messages': _messages_data(ticket)})
    if ticket.escalated:
        return JsonResponse({'error': 'Заявката вече е при консултант и се затваря от екипа.'}, status=403)
    last_message = ticket.messages.filter(author_type='visitor').last()
    notice = 'This ticket is now closed and has been moved to Archived. Thank you!' if last_message and _is_english(last_message.text) else 'Този билет е затворен и е преместен в Архивирано. Благодарим ви!'
    SupportMessage.objects.create(ticket=ticket, author_type='bot', text=notice)
    ticket.status = 'archived'
    ticket.save()
    return JsonResponse({'ticket': str(ticket.public_id), 'number': ticket.pk, 'status': ticket.status, 'escalated': ticket.escalated, 'messages': _messages_data(ticket)})

# --- Staff & Admin Portal ---
@staff_member_required
def staff_dashboard(request):
    pending_users = UserProfile.objects.filter(is_approved=False).count()
    # Make sure this points to your template file
    return render(request, 'dashboard.html', {'pending_count': pending_users})


@user_passes_test(is_support_staff, login_url='team:support_login')
def support_dashboard(request):
    tickets = SupportTicket.objects.prefetch_related('messages').all()
    return render(request, 'support_dashboard.html', {
        'tickets': tickets,
        'ai_count': tickets.filter(status='active', escalated=False).count(),
        'new_count': tickets.filter(status='active', escalated=True).count(),
        'handled_count': tickets.filter(status='handled').count(),
        'archived_count': tickets.filter(status='archived').count(),
        'ticket_statuses': SupportTicket.STATUS_CHOICES,
    })


@user_passes_test(is_support_owner, login_url='team:support_login')
def support_access_manage(request):
    if request.method == 'POST':
        action = request.POST.get('action')
        if action == 'add':
            egn = request.POST.get('egn', '').strip()
            full_name = request.POST.get('full_name', '').strip()
            email = request.POST.get('email', '').strip()
            password = request.POST.get('password', '')
            if not all((egn, full_name, email, password)):
                messages.error(request, 'Попълнете име, потребител, имейл и парола.')
            elif UserProfile.objects.filter(egn=egn).exists():
                messages.error(request, 'Този потребител вече съществува.')
            elif len(password) < 8:
                messages.error(request, 'Паролата трябва да е поне 8 символа.')
            else:
                person = UserProfile.objects.create_user(
                    egn=egn, full_name=full_name, email=email, password=password,
                )
                person.is_staff = True
                person.is_approved = True
                person.role = 'coach'
                person.save(update_fields=['is_staff', 'is_approved', 'role'])
                messages.success(request, f'Добавен е Support достъп за {full_name}.')
        elif action in ('toggle', 'password'):
            person = get_object_or_404(UserProfile, id=request.POST.get('user_id'))
            if person.pk == request.user.pk and action == 'toggle':
                messages.error(request, 'Не можете да махнете собствения си достъп.')
            elif action == 'toggle':
                person.is_staff = not person.is_staff
                person.save(update_fields=['is_staff'])
                messages.success(request, 'Достъпът е обновен.')
            else:
                password = request.POST.get('password', '')
                if len(password) < 8:
                    messages.error(request, 'Новата парола трябва да е поне 8 символа.')
                else:
                    person.set_password(password)
                    person.save(update_fields=['password'])
                    messages.success(request, 'Паролата е сменена.')
        return redirect('team:support_access_manage')

    staff_accounts = UserProfile.objects.filter(is_staff=True).order_by('full_name')
    return render(request, 'support_access_manage.html', {'staff_accounts': staff_accounts})


@user_passes_test(is_support_staff, login_url='team:support_login')
def support_ticket_detail(request, public_id):
    ticket = get_object_or_404(SupportTicket.objects.prefetch_related('messages'), public_id=public_id)
    if request.method == 'POST':
        if ticket.status == 'archived':
            messages.info(request, 'Този билет е маркиран като Изпълнен и не може да се редактира.')
            return redirect('team:support_ticket_detail', public_id=ticket.public_id)
        if not ticket.escalated:
            messages.info(request, 'Този разговор все още се обработва автоматично.')
            return redirect('team:support_ticket_detail', public_id=ticket.public_id)
        text = request.POST.get('text', '').strip()
        status = request.POST.get('status', ticket.status)
        if text:
            SupportMessage.objects.create(ticket=ticket, author_type='staff', author=request.user, text=text[:2000])
            if status == 'active':
                status = 'handled'
            if ticket.sender_email:
                send_support_staff_reply_email(ticket, text[:2000], staff_name=request.user.full_name)
        was_archived = ticket.status == 'archived'
        if status in dict(SupportTicket.STATUS_CHOICES):
            ticket.status = status
        ticket.save()
        if not was_archived and ticket.status == 'archived':
            SupportMessage.objects.create(ticket=ticket, author_type='bot', text='Билетът е маркиран като Изпълнен и е затворен.')
            if ticket.sender_email:
                send_support_closed_email(ticket, staff_name=request.user.full_name)
        return redirect('team:support_ticket_detail', public_id=ticket.public_id)
    return render(request, 'support_ticket_detail.html', {'ticket': ticket})


def support_login(request):
    if request.user.is_authenticated and request.user.is_staff:
        return redirect('team:support_dashboard')
    error = ''
    if request.method == 'POST':
        user = authenticate(request, username=request.POST.get('username', ''), password=request.POST.get('password', ''))
        if user and user.is_staff:
            login(request, user)
            return redirect(request.POST.get('next') or 'team:support_dashboard')
        error = 'Невалидни данни за вход или нямате достъп до Support.'
    return render(request, 'support_login.html', {'error': error, 'next': request.GET.get('next', '')})


def support_logout(request):
    logout(request)
    return redirect('team:support_login')

@user_passes_test(is_admin_or_head_coach)
def approval_dashboard(request):
    if request.method == "POST":
        user_id = request.POST.get('user_id')
        action = request.POST.get('action')
        user = get_object_or_404(UserProfile, id=user_id)
        note = request.POST.get('note', '')
        if action == 'approve':
            user.is_approved = True
            user.save()
            messages.success(request, f"Approved {user.full_name}.")
            try:
                from .models import ApprovalLog
                ApprovalLog.objects.create(actor=request.user, target=user, action='approve', note=note or 'Approved via dashboard')
            except Exception:
                pass
        elif action == 'deny':
            try:
                from .models import ApprovalLog
                ApprovalLog.objects.create(actor=request.user, target=user, action='deny', note=note or 'Denied via dashboard')
            except Exception:
                pass
            user.delete()
            messages.success(request, f"Denied {user.full_name}.")
        return redirect('team:approval_dashboard')
    
    pending_users = UserProfile.objects.filter(is_approved=False)
    return render(request, 'approval_dashboard.html', {'pending_users': pending_users})

@user_passes_test(is_admin_or_head_coach)
def manage_roles_view(request):
    users = UserProfile.objects.exclude(id=request.user.id)
    if request.method == "POST":
        user_id = request.POST.get('user_id')
        new_role = request.POST.get('role')
        target_user = get_object_or_404(UserProfile, id=user_id)
        old_role = target_user.role

        # Prevent assigning owner through this UI
        if new_role == 'owner' and target_user.role != 'owner':
            messages.error(request, 'Owner role may not be assigned through this interface.')
            return redirect('team:manage_roles')

        target_user.role = new_role
        target_user.save()
        messages.success(request, f"Updated {target_user.full_name} to {new_role}.")
        try:
            from .models import ApprovalLog
            ApprovalLog.objects.create(actor=request.user, target=target_user, action='role_change', note=f"{old_role} -> {new_role}")
        except Exception:
            pass
        return redirect('team:manage_roles')
    return render(request, 'manage_roles.html', {'users': users})
