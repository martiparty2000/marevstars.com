from datetime import date, time

from django.db import migrations


UPDATED_FIXTURES = [
    (1, date(2026, 9, 13), time(10, 0), 'ДФК „Юнак“ (U15)', 'ФК Марев Старс (U15)', 'Стадион „Цоньо Василев“', 3, 0),
    (2, date(2026, 9, 20), time(13, 0), 'ФК Марев Старс (U15)', 'ФК „Волов – Шумен 2007“ (U15)', 'Спортпалас', 0, 1),
    (3, date(2026, 9, 27), time(10, 0), 'ФК Фратрия (U15)', 'ФК Марев Старс (U15)', 'Градски стадион Суворово', 6, 0),
    (4, date(2026, 10, 4), time(10, 0), 'ФК Марев Старс (U15)', 'ПФК Черно море (U15)', 'Спортпалас', 0, 2),
    (5, date(2026, 10, 11), time(10, 0), 'ФК Добруджа 1919 (U15)', 'ФК Марев Старс (U15)', 'Дружба Изкуствен', 5, 1),
    (6, date(2026, 10, 18), time(13, 0), 'ФК Марев Старс (U15)', 'ФК Дунав от Русе (U15)', 'Спортпалас', 0, 2),
    (7, date(2026, 11, 18), time(16, 0), 'ПФК Лудогорец 1945 (U15)', 'ФК Марев Старс (U15)', 'Стадион „Гнездо на орли“', 5, 1),
    (8, date(2026, 11, 2), time(13, 0), 'ФК Марев Старс (U15)', 'ФК Аксаково (U15)', 'Спортпалас', None, None),
    (9, date(2026, 11, 8), time(13, 0), 'ФК „Светкавица – 2014“ (U15)', 'ФК Марев Старс (U15)', 'Стадион „Неделчо Камов“', 4, 0),
    (10, date(2026, 11, 15), time(9, 0), 'ФК Марев Старс (U15)', 'ФК Спартак 1918 (U15)', 'Спортпалас', 1, 0),
    (11, date(2026, 11, 22), time(10, 0), 'ФК Олимпик (U15)', 'ФК Марев Старс (U15)', 'Спортпалас', 0, 2),
]


def apply_official_scores(apps, schema_editor):
    Fixture = apps.get_model('team', 'Fixture')
    for round_number, match_date, match_time, home_team, away_team, venue, home_score, away_score in UPDATED_FIXTURES:
        Fixture.objects.update_or_create(
            round_number=round_number,
            defaults={
                'match_date': match_date,
                'match_time': match_time,
                'home_team': home_team,
                'away_team': away_team,
                'venue': venue,
                'home_score': home_score,
                'away_score': away_score,
            },
        )


class Migration(migrations.Migration):
    dependencies = [('team', '0014_alter_emailotp_purpose')]

    operations = [
        migrations.RunPython(apply_official_scores, migrations.RunPython.noop),
    ]
