# Radarium — журнал изменений

> Период: **с 06.04.2026** по состояние репозитория на **01.12.2026**.

---

## 2026-12-01

### Профиль builders: union специализаций на витрине
- Режим по умолчанию `AUTHOR_SPECIALITY_SELECTION_MODE=union`: на автора вешаются **все** спец. из evidence Active+Complete постов (до `AUTHOR_SPECIALITY_MAX`), без secondary-порогов share/support.
- Старый отбор: `AUTHOR_SPECIALITY_SELECTION_MODE=thresholds`. После деплоя — `config:clear` и `app:builders:rematch_specialities` (или rebuild).

### Витрина builders: найм не возвращается, красные флаги заказчика
- Новый красный флаг найма (причина `post_text_hiring_or_staffing_signal`): «нужно/нужен/надо/требуется» **в любом месте** текста, «есть (такой) объём», «объём/фронт работ», «муж на час», «предлагайте цену», «для ИП/самозанятых», «только граждане/славяне», «проживание», «инструмент/расходники даю», «оплата каждые…», «заработок», ставка ₽/м² — если нет самопрезентации исполнителя. Нейтральные обороты («если нужно — звоните», «кому нужен», «при необходимости») не считаются.
- Самопрезентация (`looksLikeSelfOffer`): «выполняем/выполнит/делаем/предлагаем/занимаемся/наша бригада/ищу заказ…». Слова про вид работ (штукатурка, кладка, монтаж, монолит) исполнителя не доказывают.
- gig-сигнал больше не гасится словами про вид работ — только самопрезентацией.
- `disable-active-builders-hiring-text` снимает по всем причинам (как раньше).
- `app:catalog:restore-builders-cleared-by-heuristics --dry-run` / `--apply`: возвращает **только** при чистых эвристиках И самопрезентации; найм/заказ не возвращает. `--explain` показывает отклонённые с правилом (`rule=`), `--match=regex` фильтр по тексту.
- Причина потери металл/кровля/гидро/монолит: блок «чертежи КМ/КМД» стоял перед проверкой полевого исполнителя. Теперь сайты/визуал/коллажи режутся всегда, чертежи — если нет явного производства («изготовим», «обработка металла», «кровельные», «гидроизоляция», «монолитные работы», «свободные бригады»).
- `restore --redirected [--since-days=7]` откатывает ошибочный перенос в проектировщиков (Builder restore + удаление Specialist на этот пост).
- `app:catalog:locate-builder-posts --like=слово --like=слово2`: где лежит пост (Builder/Specialist, в т.ч. удалённые), статус разбора, вердикт и сработавшее правило.

### Витрина builders: оффтоп вне каталога + матч ремонт/монтаж
- Сборка мебели — hard-block (`out_of_builder_scope`); сайты/визуал/чертежи — non-field (даже при слове «ремонт» в тексте). Остальной стройкаталог на витрине без сужения.
- В словарь: сильные корни `ремонт`/`ремонтн`, `монтаж`/`монтажн` — чтобы офферы с ремонтом/монтажом/отделкой получали спец.
- После деплоя: `migrate`, `rematch_specialities`, `app:catalog:disable-active-builders-hiring-text`.

### Словарь builders: морфокорни ключей (волна 2)
- Добиты корни под «явные» офферы без спец.: `плитк`, `отделк`, `ремонт под ключ`, `огражден`/`перила`, `смет`/`кс-2`, `мебел`, `бань`/`саун`, `озеленен`, `бульдозер`/`jcb`, `ангар`, …
- Миграция `2026_12_01_110000_resync_builder_dictionary_keywords_morphology_v2`. После деплоя: `migrate`, `app:builders:rematch_specialities`.

### Словарь builders: морфокорни ключей
- В `key_words` добавлены корни/словоформы под склонения из витрины (`плиточн`, `маляр`, `сварочн`, `вентиляц`, `слаботочн`, `монолитчик`, `натяжн`, `кровл`, …).
- `/` в тексте нормализуется в пробел (`вентиляции/кондиционирования`).
- Миграция `2026_12_01_100000_resync_builder_dictionary_keywords_morphology`. После деплоя: `migrate`, затем для sentinel-авторов — `app:builders:rematch_specialities` (или точечный пересчёт).

### Витрина builders: «Специализация не определена»
- Complete-карточки без матча словаря публикуются как `Active` со служебной специализацией «Специализация не определена» (hiring/non-service по-прежнему в модерации).
- В фильтре `/builders` пункт первым в списке; выбор показывает только авторов без реальной специализации ни по одному Active-сообщению.
- Бэкфилл: `app:builders:publish_unspecified_speciality --dry-run` / `--apply`.

### Витрина builders: специализации без потолка «3»
- Убран жёсткий лимит 3 специализации на автора (мягкий потолок 100, отбор по прежним порогам профиля).
- В колонке «Специализация» только названия листьев, без префикса группы.
- В фильтре убран пункт «Вся группа»; клик по названию группы ищет по всей группе (id корня).

## 2026-10-26

### Алерты Ollama и отчёт каналов проектировщиков
- `app:ai:health-check` передаёт в алерт число builder-постов в очереди так же, как проверка Яндекса. Если подсчёт очереди падает, уведомление о недоступности Ollama всё равно уходит.
- `app:channels:enable-specialists` больше не помечает каналы на Ollama Qwen предупреждением «не YandexGPT». Предупреждение остаётся только для провайдера, которого разбор проектировщиков не знает.

## 2026-10-22

### Промпт строителей: проектирование уходит в свой раздел
- Предложение выпустить проект, документацию, чертёж или 3D-модель не считается предложением строительной услуги.
- Такой пост в разборе строителей уходит в каталог проектировщиков. Если автор уже есть среди проектировщиков, новое сообщение дописывается в его корпус, без второй карточки человека. Если автора ещё нет — создаётся карточка проектировщика.
- Текст отсечения из каталога строителей: `BuilderOllamaParsePrompt`, Pass 1 и запасной Pass 2. Перенос: `BuilderNonFieldSpecialistRedirect`. Миграция `2026_10_22_190000_reject_design_offers_in_builder_prompts` обновляет промпт Qwen.

### Тест парсинга: прогон больше не остаётся в «ожидает»
- Кнопка на сайте запускала php-fpm вместо консольного PHP, процесс сразу завершался, и через несколько минут страница показывала «Фоновый процесс не стартовал».
- Теперь в фон уходит `/usr/bin/php` (или другой CLI, не fpm), а каждую минуту планировщик подхватывает ожидающий прогон командой `app:parsing-accuracy-test --pending`. Ошибка старта пишется в `storage/logs/parsing-accuracy-test.log`.

## 2026-10-21

### Тест точности отбора строителей
- В админке раздел «Тесты парсинга» → «Строительство». Кнопка «Запустить тест» очищает прошлый результат, выбирает до 300 случайных сырых сообщений Telegram (одно на автора) и прогоняет их локальной моделью с текущим системным промптом строителей.
- В таблицу попадают только сообщения, которые модель отнесла к предложению услуги. Посты и каталог не меняются. Команда: `app:parsing-accuracy-test`.

### Промпт разбора строителей под Qwen 3.5-9B
- Системный промпт Pass 2 переписан под non-thinking Qwen 3.5-9B: правила `type` по первому совпадению, без `/no_think` и XML-обёрток, полная JSON-схема в конце. Текст: `App\Services\BuilderOllamaParsePrompt`.
- Миграция `2026_10_21_160000_replace_builder_ollama_parse_prompt` подставляет его только в источники строителей с `ollama_qwen` (где промпт уже был) и в пресет этой модели. Промпт Яндекса, пресет «Все ИИ обработчики» и общий fallback `builder_pass2_default_prompt` не меняются.
- Запросы к Ollama и `app:ai:health-check` для адреса `79.175.45.41` сами отправляют заголовок `Host: 192.168.88.127:11434`. Отдельная строка в `.env` не нужна. Миграция `2026_10_21_180000_set_ollama_router_host_header` пишет то же значение в опции сервиса ИИ, чтобы его было видно в админке.

### Каталог builders: кадровый аутсорс не проходит отбор
- Сообщения HR-агентств («подбор персонала», «закрою вакансию», кадровый голод, рекрутинг) больше не считаются предложением строительной услуги. Самопрезентация «меня зовут» их не пропускает.
- Такие посты получают `DontMatch` и карточку не создают (Pass 1 и эвристика пайплайна). Поставка рабочих на объект (разнорабочие, монтажники, бригада) по-прежнему проходит.
- Уже опубликованные карточки снимаются командой `app:catalog:disable-active-builders-hiring-text`.

### Профиль специализаций builders: без текстового попадания поле пустое
- Специализация попадает в каталог только если текст сообщения совпал со справочником. Ответ ИИ больше не назначает специализацию сам по себе (так к HR-объявлению прилипали «Монолит» и «Фундаменты»).
- Короткий корень (до 4 букв) больше не захватывает чужое слово хвостом до 4 букв: «пол» внутри «полному» больше не даёт «Стяжку».
- При агрегации старого evidence строки с `text_score = 0` не учитываются. Версия матчера по умолчанию — `v4`. После деплоя: `AUTHOR_SPECIALITY_MATCHER_VERSION=v4`, `config:clear`, `backfill_speciality_evidence --force`, `rebuild_author_specialities`.

## 2026-10-20

### Каталог: проектировщики/визуализаторы уходят из builders
- `BuilderNonFieldSpecialistRedirect`: если автор уже есть в `specialists` (Active/InModeration) — soft-delete **всех** его `Builder` без повторного импорта; после успешного создания Specialist тоже чистятся все Builder автора.
- Расширена эвристика `shouldRedirectToSpecialist`: проектировщик, архитектор, ландшафтный дизайн, Lumion/Twinmotion/SketchUp, «визуализация», дизайнер интерьера.
- Команда `app:catalog:redirect-non-field-builders-to-specialists` учитывает `already_specialist` и считает удалённые builder-карточки.

### Профиль специализаций builders: меньше «пустых» профилей
- Причины lost: AI матчил только title (не `key_words`); leaf-first глушил группу при слабом листе; `primary_score_min=0.25` отсекал scores ~0.226; слабые ключи вроде «фасад»/«аутсорс» не давали evidence.
- Фиксы: AI exact по `key_words`/`weak` + предпочтение листа при равном score; suppress родителя только при leaf `combined≥0.3`, иначе transfer AI на лист; `primary_score_min=0.20` + `primary_score_floor=0.15`; 1 distinctive weak (IDF) достаточен; словарь — фасад/аутсорс/поставка/синонимы электрики и сантехники.
- Миграция `2026_10_20_100000_resync_builder_dictionary_keywords_v3`. После деплоя: `AUTHOR_SPECIALITY_MATCHER_VERSION=v3`, `migrate`, `backfill_speciality_evidence --force`, `rebuild_author_specialities`.

## 2026-10-17

### Экспорт авторов с обнулившейся специализацией
- `app:builders:author_specialities_export`: опции `--lost-only` (pivot был, новый профиль пуст) и `--per-post` (1 строка = 1 сообщение: полный текст, AI specialities, evidence матчера, `empty_reason` = `no_leaf_evidence` | `below_threshold`). Для разбора кейсов перед снятием shadow.

## 2026-10-16

### Отчёт compare-csv: названия специализаций
- `app:builders:rebuild_author_specialities --compare-csv`: в CSV добавлены `old_speciality_titles` / `new_speciality_titles` (и `top_scores` с названиями); опция `--changed-only` пишет только авторов с отличием от текущего pivot. Для таблицы «было → стало» руководству.

## 2026-10-13

### Каталог builders / профиль специализаций автора
- Вместо склейки всех текстов автора и топ-3 по длине ключевых слов: **доказательства на пост** (`builder_post_speciality_evidence`) + **взвешенный профиль автора** (`author_speciality_scores`, `AuthorSpecialityProfiler`).
- Leaf-first: в каталог пишутся листовые специализации (группы не занимают слоты); фильтр каталога по-прежнему раскрывает группу через `expandBuilderSearchSpecialityIds`.
- Веса: частота, свежесть (полупериод ~12 мес.), дедуп репостов по хешу текста, IDF ключей словаря, `weak_key_words` / `negative_key_words`.
- Конфиг: `config/author_speciality_profile.php`, флаги `AUTHOR_SPECIALITY_PROFILE_ENABLED` / `SHADOW`, версия `AUTHOR_SPECIALITY_MATCHER_VERSION`.
- Команды: `app:builders:backfill_speciality_evidence`, `app:builders:rebuild_author_specialities`, `app:builders:author_specialities_export`, `app:builders:specialities_lint_dictionary`, `app:builders:speciality_keyword_candidates`; обновлён `app:builders:rematch_specialities`.
- Отображение чипов: `ApiPostUser::builderSpecialtiesWithShortName` сортирует по `rank` из scores.
- Тесты: `BuilderSpecialityMatcherTest`, `AuthorSpecialitySelectionTest`. Runbook: `docs/runbooks/builders-specialities-rollout.md`.

## 2026-09-07

### Каталог / агрегированный фильтр региона (строители и проектировщики)
- Выпадающий список «Регион» по умолчанию: **Москва и МО**, **Санкт-Петербург и ЛО**, **Все регионы кроме МСК и СПБ** (вместо длинного списка субъектов и городов ≥100 тыс.).
- Попадание в корзину: `region` карточки **или** `region`/название источника (`api_channels.title`). «Все регионы кроме МСК и СПБ» включает карточки без географии; в колонке региона у строителей по-прежнему видно значение или «Регион не указан».
- Откат legacy-списка: `CATALOG_REGION_FILTER_MODE=legacy` в `.env`, затем `sh gitupdate.sh` (или `config:clear`). Код: `config/catalog_region_filter.php`, `CatalogRegionFilter`, `CatalogRegionBuckets`.
- Тесты: `tests/Unit/CatalogRegionFilterTest.php`.

### Каталог строителей / колонки таблицы
- В списке `/builders` колонки: **Открытые данные**, **Регион**, **Специализация**, **Последнее сообщение** (колонки «Последний комментарий» и «Профильные навыки» убраны, освободившаяся ширина отдана специализации и последнему сообщению). Каталог проектировщиков без изменений.
- Подпись региона: агломерации → «Москва и МО» / «Санкт-Петербург и ЛО» (Балашиха, Гатчина и др. через `RussianRegionNormalizer` + `CatalogBuilderRegionDisplay`); прочие населённые пункты — как в сообщении; без географии — «Регион не указан».
- Тесты: `tests/Unit/CatalogBuilderRegionDisplayTest.php`.

### AI / очередь разбора сообщений (каталог строителей стоял на 18.06)
- **Причина простоя:** очередь разбиралась от самых старых сообщений (`post_date ASC`) партиями по 100. К 07.09 в очереди строителей скопилось 14 835 постов, самый старый — 12.02.2025, и при пропускной способности ~1300 постов в сутки ИИ разбирал архив 2023–2025 годов. За июль–сентябрь ни один пост не получил финального статуса, карточек с датой июля и позже не создавалось вообще. Парсинг Telegram, провайдер `Yandex GPT 5` и сама витрина при этом работали исправно.
- `app:ai_parse:builder` — свежие сообщения вперёд (`post_date DESC`).
- `ProcessPendingAiPosts` — порядок партии синхронизирован с командами (`ASC` только для проектировщиков), иначе проверка прогресса останавливала цепочку на первой же партии.
- `app:ai_parse:archive-stale-queue` (`AiArchiveStaleQueue`) — новая команда: убирает из очереди сообщения глубже `--months` (по умолчанию 6) в `DontMatch` с маркером `archived_stale_queue`, `--dry-run` / `--apply`, JSON-снимок id для отката. Тесты: `tests/Feature/Console/AiArchiveStaleQueueTest.php`.
- Read-only диагностика свежести каталога по стадиям (источники → очередь ИИ → результат ИИ → статус карточки → витрина) — сначала скриптом `scripts/diag_builders_catalog.php`, в тот же день перенесена в команду `app:catalog:diagnose-builders` (см. ниже).

### Документация / единый каталог docs/
- Вся документация собрана в `docs/`: справочники в корне (`ARTISAN_COMMANDS.md`, `CHANGE_LOG.md`, `RADARIUM_TECHDOC.md`, `RADARIUM_OVERVIEW.md`), пошаговые инструкции в `docs/runbooks/`, планы в `docs/plans/`, данные и архивные промпты в `docs/reference/`. Каталог `DOC/` удалён, файлы перенесены через `git mv` с сохранением истории.
- Появился индекс `docs/README.md` и пояснение `docs/reference/README.md` о том, что архивные промпты кодом не читаются (рабочие живут в `api_channels.ai_promt`, `admin_system_prompt_presets` и `config/builder_ai_pipeline.php`).
- Удалены дублирующие выгрузки апреля: `CHANGELOG_LAST_48H.md` (подмножество 72H), `CHANGELOG_LAST_72H.md` и два `gitlog_last_72h_*.txt` (сырые данные для них). Уникальные факты за 06–08.04 перенесены в этот журнал отдельными записями.
- Переименованы для единообразия: `tg_connection_problem_july09.md` → `runbooks/telegram-connection-incident-2026-07.md`, `BUILDERS_SPECIALITIES_ROLLOUT.md` → `runbooks/builders-specialities-rollout.md`.
- Обновлены все завязки на пути: правило `.cursor/rules/artisan-commands-doc.mdc`, `.gitignore` (включая игнорирование локального `docs/env` с секретами), рабочий путь к xlsx в `scripts/build_builder_speciality_json.py`, докблоки `BuilderSpecialityDictionaryData`, миграции пересида справочника, `MadelineSessionIpcCleaner` и комментарий в `config/services.php`.

### Эксплуатация / диагностика и документация
- `app:catalog:diagnose-builders` (`DiagnoseBuildersCatalog`) — диагностика каталога переехала из разового скрипта в artisan-команду; `scripts/diag_builders_catalog.php` удалён. В скрипте были захардкожены числовые значения статусов, а голова очереди читалась в порядке `post_date ASC` — после смены приоритета очереди эта секция показывала не ту партию, которую реально забирает ИИ. В команде статусы берутся из enum'ов, порядок совпадает с `app:ai_parse:builder`, месячные разрезы и глубина головы очереди настраиваются (`--since`, `--head`). Тесты: `tests/Feature/Console/DiagnoseBuildersCatalogTest.php`.
- `App\Console\Concerns\ParsesDateOption` — общий разбор опции-даты (`Y-m-d` с проверкой переполнения) для `app:catalog:purge-stale-cards` и `app:catalog:diagnose-builders`.
- `docs/runbooks/diag-builders-catalog.md` — запуск, назначение всех 12 секций вывода, таблица «что видно → диагноз → действие» и разбор инцидента 07.09.
- `docs/runbooks/queue-worker.md` — как поднимать `queue:work` на проде (cron + `flock` либо systemd) и обязательные таймауты: у задания `ProcessPendingAiPosts` `timeout = 3600`, тогда как у `queue:work` по умолчанию 60 с, а у database-очереди `retry_after = 90` — без `DB_QUEUE_RETRY_AFTER=3700` очередь выдаёт ещё выполняющееся задание второму воркеру. Ранее способ запуска воркера в проекте нигде не был зафиксирован.

### Каталог / чистка карточек по устаревшим сообщениям
- `app:catalog:purge-stale-cards` (`CatalogPurgeStaleCards`) — новая ручная команда: мягко удаляет карточки строителей или проектировщиков по сообщениям старше `--before=Y-m-d`. Понадобилась как следствие разбора архива: пока очередь шла от старых сообщений, ИИ успел создать сотни карточек по сообщениям 2023–2025 годов. Даты по умолчанию нет, режимы `--dry-run` / `--apply`, JSON-снимок id в `storage/app/catalog-purge` и готовая строка отката через `withTrashed()->restore()`. Посты-источники остаются `Complete`, поэтому карточки не пересоздаются. Тесты: `tests/Feature/Console/CatalogPurgeStaleCardsTest.php`.

### AI / устойчивость разбора ответа модели
- `App\Services\AiModelValueNormalizer` — приведение значений JSON-ответа к типу поля карточки. Модель не держит форму из промпта, и на таких ответах разбор падал, а пост уходил в `Error`:
  - по полю `contact_info` (тип `array_string`) приходила строка — прежний код брал её первый символ и отдавал в `foreach` («foreach() argument must be of type array|object, string given»);
  - по скалярным полям (`experience`, `soft_experience`) приходили вложенные структуры, по ценам — массивы («Array to string conversion»).
- `ApiAIYandex` и `ApiAIOllama` переведены на нормализатор (дублирующий код разбора убран). Тесты: `tests/Unit/Services/AiModelValueNormalizerTest.php`, `tests/Unit/ApiAIOllamaTest.php`.
- `AiBuilderPosts` — добавлен отсутствующий `use App\Services\SpecialistPostImporter`: каждый пост, попадавший в ветку переноса в каталог проектировщиков, падал с `Class "App\Console\Commands\SpecialistPostImporter" not found`.

### Публичные каталоги / порядок списка авторов
- `App\Support\CatalogLastMessage` — одно определение «последнего сообщения» для порядка строк и для колонки «Последнее сообщение»: дата берётся по постам активных карточек своей витрины.
- `/specialists` и `/builders` сортируются по этой дате (`catalog_last_post_date`) вместо `api_post_users.last_post_date`, добавлен тай-брейк по `id` — пагинация перестала «терять» и дублировать авторов при совпадающих датах. Значения `sort=last_post_date` в URL остались рабочими.
- Побочный эффект: снятая или мягко удалённая карточка больше не держит автора вверху списка, а пост из чужой витрины (вакансия, строитель) не поднимает автора в каталоге проектировщиков.
- Каталог строителей получил пакетную подгрузку последнего сообщения вместо запросов на каждую строку; детальные страницы авторов перестали запрашивать один и тот же пост по три раза.
- «История сообщений» на странице автора по-прежнему показывает все обработанные сообщения (порядок от нового к старому), но сообщения из другого раздела каталога выделены бледным шрифтом (`.post-other-catalog`) — иначе непонятно, почему первая строка истории новее блока «Последнее сообщение».
- Миграция `2026_09_07_100000_add_catalog_last_message_indexes` — индексы `bl_user_status_idx`, `bl_post_id_idx`, `sp_post_id_idx` под новые подзапросы.
- Тесты: `tests/Unit/Support/CatalogLastMessageTest.php`.

---

## 2026-09-05

### AI / повторный прогон сообщений (консолидация)
- `AiReprocessService` — единая точка возврата сообщений в `InQueue` и запуска обработки; используется админкой и CLI.
- `ProcessPendingAiPosts` (queued job) — разбирает очередь пакетами по 100 до конца; останавливается без зацикливания, если прогресса нет (ИИ недоступен).
- `app:ai_parse:requeue` (`AiRequeuePosts`) — одна команда вместо двух зеркальных: **удалены** `app:ai_parse:reset-builder-queue` и `app:ai_parse:reset-specialist-queue`. Добавлена поддержка `company` и работа сразу по всем типам (`--type=all`).
- Админка «Источники сообщений»: кнопка «Обработать необработанные сообщения» (статусы Error/Empty → `InQueue` + запуск). Смена сервиса ИИ для всех источников и массовая установка статуса `InQueue` в «Сообщения/Посты» тоже запускают обработку через тот же сервис.
- Требуется запущенный `queue:work`.

---

## 2026-08-11

### AI / мониторинг
- `app:ai:yandex-health-check` (`AiYandexHealthCheck`) — проверка доступности YandexGPT живым minimal-completion запросом по активным `api_ais` (`yandexgtp4`); интеграция с `AiProviderHealthAlertService` (баннер/алерт, endpoint `yandex.cloud`); в scheduler каждые 15 минут рядом с `app:ai:health-check` (Ollama). Тесты: `tests/Unit/Console/AiYandexHealthCheckTest.php`.

### Документация / Telegram VPN
- `docs/RADARIUM_TECHDOC.md` §6.9 синхронизирован с итогом инцидента **2026-08-06**: Reality dest `dl.google.com` + `fingerprint: firefox`, диагностика SOCKS `000` до правок Laravel, переавторизация после простоя.
- `docs/runbooks/madelineproto-vpn-routing.md` — актуальный пример Reality SNI/fingerprint; ссылка на handoff.

---

## 2026-08-07

### Specialists / операционный слой (фаза 1)
- `app:channels:enable-specialists` — инвентаризация и включение отключённых каналов проектировщиков (`--dry-run` / `--apply`); провайдер ИИ не меняется, в отчёте предупреждения если не YandexGPT.
- `PublicSpecialistCatalogScope` — общий scope каталога проектировщиков (Complete-посты); `CatalogController` переведён на него.
- `app:ai_parse:reset-specialist-queue` — зеркало builder reset (default provider — любой / обычно yandexgtp4).
- `app:ai_parse:requeue-specialist-missing-visible-posts` — requeue постов авторов без видимого Complete-сообщения.
- Runbook: `docs/runbooks/specialist-ops-phase1.md`, `docs/runbooks/specialist-channels-enable.md`, `docs/runbooks/specialist-ai-requeue-missing-visible.md`.
- **Вне скоупа фазы 1:** two-pass Ollama, hiring-эвристики builders, перевод каналов на локальный ИИ.

---

## 2026-07-15

### Telegram / MadelineProto — профилактика гонок рассылки
- `SendMessageTelegram::send()`: настройки через `MadelineConnectionConfigurator::buildSettings()`; корректный shutdown (`unset` + `API::finalize()` вместо `gc_collect_cycles()`).
- Документация: обновлён §6.5.2 в `docs/RADARIUM_TECHDOC.md`.

---

## 2026-07-08

### Production / доступ к GitLab (progs.com)
- Задокументирован runbook обновления кода на production: `docs/runbooks/production-git-pull.md`.
- Зафиксирован рабочий способ: **HTTPS** + **Deploy Token** (`read_repository`), username вида `gitlab+deploy-token-...`, сохранение через `git config --global credential.helper store`.
- Описаны типовые ошибки: SSH `Permission denied (publickey)`, `Fingerprint sha256 has already been taken`, 403 для classic PAT (нужен fine-grained с **Code: Download** или deploy token).
- В `docs/RADARIUM_TECHDOC.md` добавлен §15 со ссылкой на runbook.

---

## 2026-06-10

### Telegram / MadelineProto — восстановление и эксплуатация
- **`app:tg_auth`**: опции `--api-id`, `--api-hash`, `--qr`, `--reset`; QR-вход и 2FA; `api_hash` из `api_channels` при явном `--api-id`.
- **`MadelineConnectionConfigurator::buildSettings()`** — единые настройки для парсинга и авторизации.
- **`SCHEDULE_TG_CHAT_SEND_COMPANY_ENABLED`** — временное отключение cron-рассылки `app:tg_chat:send_company`.
- Документация: §6.9 runbook в `docs/RADARIUM_TECHDOC.md`, раздел «Восстановление сессии» в `docs/runbooks/madelineproto-vpn-routing.md`.

---

## 2026-05-15

### AI / Builder pipeline
- Уточнены промпты Pass 1 и Pass 2 в `config/builder_ai_pipeline.php`: детализированы критерии «предложение услуги» vs «мусор».
- В `CatalogPublicationBuilderNonServiceSignals` добавлена причина отсечения для компактных заказов с ценой за единицу объёма; расширены unit-тесты.
- Добавлена эвристика «низкий лексический сигнал» (spam) в `CatalogPublicationBuilderNonServiceSignals`; `AiBuilderPosts` использует новые blocking reasons.
- Команда `app:catalog:disable-active-builders-hiring-text`: активные карточки строителей с текстом найма/не-услуги переводятся в **`InModeration`** (ранее — `Disabled`); поддержка `--dry-run`.

---

## 2026-05-14

### AI / фильтрация строителей
- Доработаны regex и промпты классификации в `CatalogPublicationBuilderNonServiceSignals` и `builder_ai_pipeline` (emoji-заголовки, фразы найма подрядчиков).
- `BuilderAiPipelineRuntimeConfig`: снят модификатор `final` для гибкости расширения.

### Специализации и админка
- `AuthorCatalogSpecialitiesSync`: расширено логирование синхронизации специализаций.
- `BuilderResource`: ужесточена валидация поля специализаций.

### Регионы
- Единая нормализация через `RussianRegionNormalizer::normalize` в командах и контроллерах.
- `CatalogRegionOptions`: выпадающий список регионов строится только из канонических имён, без мусорных значений (`null`, `undefined` и т.п.).

### Web / сессии
- Время жизни сессии: **30 минут** (`SESSION_LIFETIME=30`).
- Компоненты `session-flash-banner`, `session-idle-timeout` во всех layout-ах.
- Маршрут `GET /session/csrf` — обновление CSRF-токена без перезагрузки страницы; AJAX-формы обрабатывают HTTP 419.
- Редирект после входа и dashboard: **`catalog.builders`** вместо `catalog.specialists`.

### Telegram / MadelineProto
- Информационное логирование подключения в командах `ParseTelegram*`.
- Удалена логика IPC-reconnect; упрощено управление клиентом MadelineProto (release/finalize после чтения каналов).
- Убрана настройка `MPROTO_IPC_RECONNECT_ATTEMPTS` из `.env.example` и `config/services.php`.

---

## 2026-05-13

### Telegram / MadelineProto
- Команды `ParseTelegram*` переведены на **`readTelegramChannelsWithSharedSession`**: один экземпляр MadelineProto на группу каналов с одинаковым `api_id` (меньше IPC-гонок).
- Сессии: уникальные имена `session.madeline.{apiId}`; цикл chmod для нескольких session-файлов.
- Новый post-install патч: `scripts/patch-madelineproto-exitfailure.php` (обработка `Ipc/ExitFailure.php`).

### Специализации
- `BuilderSpecialityMatcher::resolve`: параметр **`maxSpecialityIds`** — ограничение числа специализаций на автора (по умолчанию **3** через `AuthorCatalogSpecialitiesSync::DEFAULT_MAX_SPECIALITIES_PER_AUTHOR`).
- `AiBuilderPosts`, `AiSpecialistPosts`, `RematchBuilderSpecialities`: синхронизация специализаций автора после импорта через `AuthorCatalogSpecialitiesSync`.

---

## 2026-05-12

### Фильтрация «не-услуг» для строителей
- Расширены эвристики в `CatalogPublicationBuilderNonServiceSignals`: явный найм заказчиком, предложения бригад, срочные заказы, нормализация текста.
- Усилена фильтрация постов строителей с маркерами найма персонала в AI-пайплайне.
- Новая команда **`app:catalog:disable-active-builders-hiring-text`** — массовое снятие с публикации активных карточек по эвристикам найма.

---

## 2026-05-07

### Эвристики вакансий / подработок
- `BuilderVacancyGigHeuristic` и `CatalogPublicationBuilderNonServiceSignals`: проверки на частичную занятость, жильё/инструменты, численность бригады, ссылки Telegram, колонны/туры/объёмы работ, условия оплаты.
- Unit-тесты для новых правил.

### Модерация
- Поле **`api_channel_post_id`** в `moderation_alerts` (миграция, модель, формы, модальные окна на сайте).
- `ModerationAlertPostRequest`: обработка пустого `api_channel_post_id`.
- Улучшено логирование ошибок в `ModerationAlertObserver`.

### Telegram
- `ReadTelegramChats::getHistoryWithCancelledRetries` — повторные попытки при `Amp\CancelledException`.
- Конфиг `madeline_proto`: `max_history_cancel_retries`.
- Расширено логирование ошибок чтения (тип исключения + id канала).

---

## 2026-05-06

### Документация
- Обновлён `docs/RADARIUM_TECHDOC.md`: двухэтапный Builder AI pipeline (Ollama/Qwen), anti-hallucination, runtime-настройки через `configurations`.

### Каталог
- `PublicBuilderCatalogScope` / контроллеры: в выдаче строителей и специалистов учитываются только посты с **`ai_parse_status = Complete`**.

### Модерация (MoonShine)
- Новые статусы `ModerationAlertStatusEnum`: **`AiReprocessing`** («Повторная обработка»), **`RemovedFromCatalog`** («Убрано из каталога»).
- `ModerationAlertResource`: кнопки повторной ИИ-обработки и снятия с каталога; цветовая кодировка статусов.

### Админка
- `saveFilterState = true` для всех MoonShine-ресурсов.
- `ConfigurationResource`: кастомная высота textarea для длинных настроек.

---

## 2026-05-05

### CatalogPublicationGate
- Для домена Builder: эвристики hiring-текстов и коротких заказов без самопрезентации исполнителя; конфиг `catalog_publication_gate.php`; unit-тесты.

---

## 2026-05-04

### Документация
- Крупное обновление `RADARIUM_TECHDOC.md`: VK-импорт, архитектура, `CatalogPublicationGate`, репозитории настроек.

---

## 2026-04-30

### Публикация в каталог
- **`CatalogPublicationGate`**: решение об `Active` / `InModeration` после AI для builders и specialists.
- Env: `CATALOG_PUBLICATION_GATE_ENABLED`, `CATALOG_PUBLICATION_GATE_REQUIRE_SPECIALITY`.
- Лог-канал `catalog_publication_gate`.

### Модерация
- `ModerationAlertResource`: requeue поста в ИИ (`requeueAuthorPostForAi`), снятие с каталога без ИИ (`removeAuthorPostFromCatalog`).
- Фикс кнопок повторной обработки ИИ.

### AI / промпты
- Обновлены промпты для классификации вакансий/подработок.
- `AiBuilderPosts`: эвристика `BuilderVacancyGigHeuristic` — принудительная смена типа на «вакансия»; лог `builder_type_override`.

### MadelineProto
- `MadelineConnectionConfigurator`: прокси (SOCKS5/HTTP), IPv6, таймауты, file logger в `storage/logs/MadelineProto.log`.
- Убран `updateSettings` сразу после конструктора API (устранение IPC-гонок).
- Патч `patch-madelineproto-connection.php` в `composer.json` post-autoload-dump.
- Env: `MPROTO_IPV6_ENABLED`, `MPROTO_PROXY_*`, `MPROTO_CONNECTION_TIMEOUT`.

### Отчёты
- `ActiveAuthorsReportActionController`: корректная фильтрация статусов через `array_filter` с ключами.

---

## 2026-04-29

### MadelineProto
- Централизованная настройка подключения через `MadelineConnectionConfigurator` в `ReadTelegramChats`, `TelegramProfilesPhoto`, `SendMessageTelegram`.
- Параметры прокси в `.env.example`.

---

## 2026-04-25

### Отчёт «Уникальные авторы» (MoonShine)
- Новая страница **`ActiveAuthorsReportPage`** с фильтрами и пагинацией.
- Серия UI-фиксов: шапка отчёта, колонки, вертикальная пагинация, улучшение интерфейса.

### Прочее
- Фикс системного промпта для строительных сообщений.
- Команда/логика возврата постов авторам, потерявшим привязку сообщений.

---

## 2026-04-24

### Регионы и поиск
- Крупная переработка определения и поиска по регионам/городам (`RussianRegionNormalizer`, `config/regions.php`).
- Выпадающий список регионов: только реальные канонические значения; fix `null` в select.
- Fix неактуальных сообщений на экране поиска.

### Админка / модерация
- Кнопка изменения статуса ИИ для сообщений в модерации.
- Серия фиксов редактирования записей строительства в MoonShine.
- Внедрение обновлённого справочника специализаций (правки Анны).
- Правка выпадающего списка поиска по специализациям.

---

## 2026-04-21

### Справочник специализаций
- Переработан справочник специализаций для области «строительство» и механизм матчинга (`BuilderSpecialityMatcher`, миграции словаря).

---

## 2026-04-15

### Админка (MoonShine)
- Откат к базовому дизайну админ-панели после сбоя темы.
- Коррекция ширины панели фильтров.

---

## 2026-04-14

### Админка / пользователи
- Редакция фильтров MoonShine.
- Поле **последний логин пользователя** в `UserResource`.

---

## 2026-04-13

### Строители / UI
- Карточка строителя приведена к виду карточки специалиста.

### AI / откат обработки
- Команда **`app:ai_parse:reset-builder-queue`** (`AiResetBuilderQueue`): массовый возврат builder-постов в `InQueue` по диапазону дат и провайдеру (`--dry-run`).
- При requeue удаляются старые записи `Builder` с тем же `api_channel_post_id`.
- Фильтры по `ai_date` и AI-провайдеру.

---

## 2026-04-08

### VK как источник данных
- Первая реализация импорта постов из **групп ВКонтакте** (`ReadVkGroups`, `VkApiClient`, команды `app:vk_parse:*`).
- `ApiChannelSourceEnum`: значение `vk`.
- Объявление VK-группы на лендинге.

### Админка
- Mass edit AI-полей и mass delete для сообщений (`ApiChannelPostResource`).

### Каталог / контакты
- Обработка контактных данных в тексте последнего сообщения: декодирование HTML-сущностей и уточнённые регулярные выражения под телефоны и Telegram-упоминания.

---

## 2026-04-07

### Каталог / производительность
- Ускорены выборки каталога проектировщиков (`CatalogController`, `ApiPostUser`), миграция `2026_04_07_120000_add_catalog_performance_indexes` с индексами под `/specialists`; отдельным коммитом устранена ошибка 500, появившаяся после оптимизации.

### Каталог / последнее сообщение и размытие контактов
- В списках проектировщиков и строителей последнее целевое сообщение показывается целиком, без усечения по строкам и символам.
- `ApiPostUser::prepareLastPostText()` и `wrapContactDataWithBlur()`: нормализация строки (UTF-8, `html_entity_decode`, удаление невидимых символов) и набор регулярных выражений (телефоны, `tg:`/`telegram:`, e-mail, ссылки мессенджеров, `@username`). Распознанные контакты оборачиваются в `<span class="last-post-contact-blur">` и размываются, пока контакт не открыт.
- Компоненты `author-row.blade.php`, `author-builder-row.blade.php`, стили `.author-last-post-full` и `.last-post-contact-blur`.

### UI / лендинг
- Переключение «Строители / Проектировщики» табами: компонент `catalog-search-tabs.blade.php`, правки форм поиска и подключение в layout `global`/`landing`.
- Версия `v2/css/styles.css` в query-параметре берётся из `filemtime`, поэтому после деплоя клиент получает актуальный CSS без ручного изменения `?v=`.
- Скрыт блок «Создатель Радарума» на главной.
- Исправлены ошибка экрана входа и зависание popup SIGN IN.

### AI / разбор ответа модели
- `AiModelJsonReplyDecoder` — декодирование JSON-ответов ИИ и выравнивание контракта `parseResponse()` в `ApiAIOllama` и `ApiAIYandex` (возврат `null` ломал тип). Тесты: `tests/Unit/AiModelJsonReplyDecoderTest.php`.

### Админка
- Новому каналу-источнику автоматически подставляется актуальный системный промпт (`ApiChannelResource`, `AiSystemPromptAdminService`).

---

## 2026-04-06

### Админка / системные промпты (MoonShine)
- Управление системными промптами по областям: `AdminSystemPromptScope`, `AdminSystemPromptPreset`, страницы `SystemPromptPage`, `BuilderSystemPromptPage`, `SpecialistSystemPromptPage`, сервис `AiSystemPromptAdminService`, миграции `create_admin_system_prompts_table` и `create_admin_system_prompt_presets_table`, представления редактора и списка промптов. Далее — серия правок совместимости с текущей версией MoonShine, набора моделей ИИ и дизайна.

### Инфраструктура
- В репозиторий попали полные дампы БД (`backup.sql`, `backup_before_restore.sql`, `backup/radarium_2026*.sql`) при подготовке к восстановлению. Хранить дампы в git не следует: растёт размер репозитория и появляется риск утечки продакшен-данных.

---

## Сводка по новым CLI-командам (за период)

| Команда | Назначение |
|---------|------------|
| `app:vk_parse:specialist\|builder\|company` | Парсинг стен VK |
| `app:ai_parse:reset-builder-queue` | Откат AI-обработки builder-постов |
| `app:catalog:disable-active-builders-hiring-text` | Снятие с публикации карточек с текстом найма |

## Сводка по ключевым env-переменным (за период)

| Переменная | Назначение |
|------------|------------|
| `VK_SERVICE_TOKEN`, `VK_*` | VK API |
| `CATALOG_PUBLICATION_GATE_*` | Ворота публикации в каталог |
| `CATALOG_REGION_FILTER_MODE` | Фильтр региона каталога: `aggregated` (по умолчанию) или `legacy` |
| `BUILDER_AI_TWO_PASS_OLLAMA_ENABLED` | Two-pass pipeline для Qwen |
| `MPROTO_PROXY_*`, `MPROTO_IPV6_ENABLED` | MadelineProto сеть |
| `SESSION_LIFETIME` | Таймаут сессии (30 мин) |

- 2026-12-01: эвристики — разовая подработка от заказчика (задача инфинитивом + одна фиксированная сумма, без самопрезентации) → customer_request_without_offer; «предлагаю 6500 руб» больше не считается самопрезентацией; Revit/BIM-хэштеги без производства → не полевая услуга; restore не требует parse_status=Complete.

- 2026-12-01: эвристики найма — исполнитель-бригада/организация («Мы — подрядная организация», «берём на подряд», «бригада … возьмут объём», «готова взять», «сдадим в аренду») считается самопрезентацией; вопрос-зацепка «Нужен X? Мы сделаем» и «возьмём объём работ» не красные флаги; «славян» — флаг только рядом с «нужны/только/ищем»; исправлен стем «нужен» в нейтральных оборотах.
