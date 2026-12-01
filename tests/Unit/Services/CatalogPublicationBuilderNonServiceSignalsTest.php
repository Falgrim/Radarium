<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\CatalogPublicationBuilderNonServiceSignals;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CatalogPublicationBuilderNonServiceSignalsTest extends TestCase
{
    private CatalogPublicationBuilderNonServiceSignals $signals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signals = new CatalogPublicationBuilderNonServiceSignals;
    }

    #[DataProvider('performerOfferOrJobSeekerSamples')]
    public function test_performer_offer_or_job_seeker_is_not_hiring(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertNotContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_HIRING,
            $reasons,
            'Не должно считаться наймом: '.$text
        );
    }

    #[DataProvider('recruitmentAgencySamples')]
    public function test_recruitment_agency_pitch_is_hiring_even_with_self_introduction(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_HIRING,
            $reasons,
            'Кадровый аутсорс не должен попадать в каталог строителей: '.mb_substr($text, 0, 80)
        );
        $this->assertContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_HIRING,
            CatalogPublicationBuilderNonServiceSignals::pipelineHardBlockReasonCodes()
        );
    }

    #[DataProvider('constructionStaffingSamples')]
    public function test_construction_labor_supply_is_not_recruitment_agency(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertNotContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_HIRING,
            $reasons,
            'Поставка рабочих на объект остаётся услугой строителя: '.mb_substr($text, 0, 80)
        );
    }

    public static function recruitmentAgencySamples(): array
    {
        return [
            'hr_outsourcing_stepan' => [<<<'TXT'
Услуги HR на аутсорсе! Закрою любую вакансию за 1000 рублей! Приветствую! Меня зовут Степан, и я помогу вашему бизнесу найти идеальных сотрудников. Больше никакого кадрового голода! Что я предлагаю: - Подбор персонала под любые задачи и требования. - Работа по всему миру и любым регионам РФ. - Официальное сотрудничество с физ. и юр. лицами. - Стоимость — всего 1000 рублей за человека! Условия работы: Работаем по полному авансированию. Даём 100% гарантию результата — вакансия точно будет закрыта целевым кандидатом. Связаться со мной: +79069343657 (Степан)
TXT],
            'vacancy_closing' => ['Закроем любую вакансию под ключ. Кадровое агентство, подбор сотрудников по всей РФ.'],
            'recruiter_with_trades' => ['Подбор персонала: каменщики, прорабы, инженеры. Рекрутинг для строек, закроем вакансию за 2 недели.'],
        ];
    }

    public static function constructionStaffingSamples(): array
    {
        return [
            'crew_on_site' => ['Предоставляем разнорабочих и монтажников на объект. Аутстаффинг бригад, выезд по области.'],
            'named_finisher' => ['Меня зовут Иван. Выполняем штукатурку и малярные работы, бригада 4 человека.'],
        ];
    }

    #[DataProvider('customerHiringSamples')]
    public function test_customer_hiring_still_detected(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_HIRING,
            $reasons,
            'Должно считаться наймом: '.$text
        );
    }

    #[DataProvider('spamOrLowLexicalSamples')]
    public function test_spam_or_low_lexical_detected(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_SPAM_OR_LOW_LEXICAL_SIGNAL,
            $reasons,
            'Должно считаться спамом/низким сигналом: '.$text
        );
    }

    #[DataProvider('performerOfferOrJobSeekerSamples')]
    public function test_performer_samples_not_flagged_as_spam(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertNotContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_SPAM_OR_LOW_LEXICAL_SIGNAL,
            $reasons,
            'Ложное срабатывание спама на примере исполнителя: '.mb_substr($text, 0, 80)
        );
    }

    #[DataProvider('nonFieldConstructionSamples')]
    public function test_should_redirect_to_specialist(string $text): void
    {
        $this->assertTrue(
            $this->signals->shouldRedirectToSpecialist($text),
            'Должно перенаправляться в проектировщики: '.mb_substr($text, 0, 80)
        );
    }

    #[DataProvider('nonFieldConstructionSamples')]
    public function test_non_field_construction_service_detected(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_NON_FIELD_CONSTRUCTION,
            $reasons,
            'Должно считаться нецелевой услугой (проектирование/дизайн/визуализация): '.mb_substr($text, 0, 80)
        );
    }

    #[DataProvider('fieldConstructionPerformerSamples')]
    public function test_field_construction_performers_not_flagged_as_non_field(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertNotContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_NON_FIELD_CONSTRUCTION,
            $reasons,
            'Ложное срабатывание на полевого исполнителя: '.mb_substr($text, 0, 80)
        );
    }

    public static function nonFieldConstructionSamples(): array
    {
        return [
            'ux_ui_designer' => [<<<'TXT'
Создам сайт для вашего бизнеса или каталога услуг
Я UX/UI дизайнер сайтов.
Создаю лендинги, многостраничные сайты, интернет-магазины.
Могу разработать только дизайн или помимо дизайна сверстать сайт на Тап Топ/Тильде.
https://www.behance.net/gallery/238731201/Online-store
TXT],
            'visualizer' => [<<<'TXT'
#визуализатор #услуга
Привет! Я предоставляю услуги 3D визуализатора
Цена: 7$ м2
4 ракурса на помещение, 2 включенных круга правок
3ds max, corona
TXT],
            'revit_drafter' => [<<<'TXT'
#услуга #рабочаядокументация #чертежник #Revit
Добрый день.
Разрабатываю рабочую документацию дизайн-проектов. Работаю в ревите, имеется свой шаблон.
Цена: 600 руб. м²
TXT],
            'project_team' => [<<<'TXT'
Опытная команда проектировщиков выполнит:
- Разработка низкополигональных и высокополигональных моделей по требованиям МКА.
- IFC для АГР
- Раздел ГП, АР, КР, КЖ, КМ, ЭС, СС, ОВ, ТС, ВК, НВ и т.д.
- 3D визуализация.
- 360° панорама.
TXT],
            'freelance offer' => ['#подработка #работа #фриланс #Revit #удаленнаяработа Здравствуйте Предлагаю услуги выполнения чертежей'],
            'remote service' => ['#услуга #удаленно #Revit #дизайнпроект #чертежник Добрый день! Меня зовут Анастасия'],
            'drafter help hashtag' => ['#чертежник #помогу Добрый день! меня зовут Дина Лазарева, закончила МГСУ по направлению'],
            'bim developer pitch' => ['#revit #BIM #BIM-разработчик Доброго времени суток коллеги! У всех нас бывают сжатые сроки'],
            'architect_projects' => ['Добрый день! Меня зовут Ирина, я выполняю архитектурно-строительные проекты домов'],
            'interior_visualizer' => ['Добрый день! Меня зовут Андрей, я #визуализатор #интерьеров'],
            'plain_projector' => ['Здравствуйте! Я проектировщик, выполняю разделы АР и КЖ, работаю удалённо'],
            'landscape_designer' => ['Предлагаю услуги ландшафтного дизайна участков и проекты благоустройства'],
            'lumion_viz' => ['Делаю 3D визуализацию в Lumion и Twinmotion, портфолио по запросу'],
            'interior_designer_role' => ['Я дизайнер интерьера, разрабатываю дизайн-проекты квартир и домов'],
            'site_for_repair_masters' => ['Сделаю вам сайт бесплатно. Делаю сайты для мастеров по ремонту квартир с гарантией результата.'],
            'visualizer_mentions_repair' => ['Хотите увидеть, как будет выглядеть ваш ремонт до начала работ? Я Полина, дизайнер-визуализатор. Создаю концептуальный дизайн проект.'],
            'drawings_km_kmd' => ['Предлагаю услуги по разработке чертежей КМ, КМД, КЖ, АР и КР. А также их расчетов в Lira Sapr, PKPM и YJK.'],
            'plans_collages' => ['есть свободные окошки на рабочую документацию, планировки, коллажи на ближайшие 3 недели'],
            'drafting_km_kmd_buildings' => ['✅ Выполняю разработку чертежей разделов КМ и КМД для зданий и металлоконструкций. Опыт работы 8 лет'],
            'revit_monolith_tags' => ['# Revit#Монолит любой сложности'],
        ];
    }

    #[DataProvider('outOfBuilderScopeSamples')]
    public function test_out_of_builder_scope_detected(string $text): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_OUT_OF_BUILDER_SCOPE,
            $reasons,
            'Должно быть вне каталога builders: '.mb_substr($text, 0, 80)
        );
        $this->assertContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_OUT_OF_BUILDER_SCOPE,
            CatalogPublicationBuilderNonServiceSignals::pipelineHardBlockReasonCodes()
        );
        $this->assertFalse(
            $this->signals->shouldRedirectToSpecialist($text),
            'Мебель/оффтоп не уходит в проектировщики'
        );
    }

    public static function outOfBuilderScopeSamples(): array
    {
        return [
            'furniture_custom' => ['Занимаемся мебелью на заказ, делаем кухни, шкафы, детские и тд. Соседям скидки.'],
            'furniture_assembly_help' => ['Подсобить со сборкой мебели. 5200₽, обед и доставка мои.'],
            'furniture_assemble_price' => ['Собрать мебель 5.000р на руки'],
            'furniture_home_help' => ['Помочь собрать мебель дома, несколько часов работы, на карту или наличными 5 700'],
        ];
    }

    public static function fieldConstructionPerformerSamples(): array
    {
        return [
            'finisher seeking gig' => ['Отделочник ищет подработку, пишите в лс'],
            'brigade offers ceilings' => ['Бригада отделочников от 5-25 человек(РФ) предлагает монтаж: подвесных потолков Armstrong'],
            'take finishing volume' => ['Возьмём объёмы по внутренней отделке помещений, бригада мастеров(2-10 человек) РФ с большим опытом'],
            'electricians seek orders' => ['Бригада электромонтажников, ищем работу. Казань, Республика Татарстан, Москва. Ищем заказы'],
            'brigade_20_workers' => ['*Москва и Московская область* Бригада рабочих, 20+ человек. Мастера-универсалы. Качественно выполняем отделку'],
            'turnkey_brigade_search' => ['В ПОИСКАХ ТОЛЬКО ОБЪЕКТЫ ПОД КЛЮЧ. Москва и Московская область Бригада рабочих, 20+ человек'],
            'smetchik' => ['🔥ИНЖЕНЕР СМЕТЧИК Составление СМЕТ КС2 КС3 УСЛУГИ СМЕТЧИКА'],
            'smet_with_sections' => ['УСЛУГИ СМЕТЧИКА Составляем Сметы, КС-2, КС-3, АР, КЖ, КР, КМ, ВК, ОВ, СС, ЭС'],
            'facade_work' => ['Устройство фасада, ремонт фасада, отделка фасада, фасадные работы'],
            'repair_and_design_execution' => ['Выполняем дизайн-проекты и ремонт квартир. Опытные мастера. Гарантия.'],
            'pto_ppr' => ['САМОЗАНЯТЫЙ СПЕЦИАЛИСТ ПТО Разработка проектов производства работ ППР'],
            'building_survey' => ['Предлагаю услуги: Обследование зданий и сооружений Строительная экспертиза'],
            'metal_fabrication' => ['Изготовление металлоконструкций и изделий Сотрудничаем с подрядчиками'],
            'malyar_with_design_word' => ['Малярно отделочный мастер. От простой косметики до дизайн проекта'],
            'turnkey_finishing' => ['Делаем ремонт под ключ с гарантией по договору. Цена от 30 тыс за кв.м.'],
            'tile_offer' => ['Делаю плитку беру объём есть бригада'],
            'internal_works' => ['Возьмём объект в работу Москва под ключ. Все внутренние работы.'],
            'metal_by_drawings' => ['Изготовим металлоконструкции по чертежам; разработка км,кмд ; Анкерные корзины, закладные;'],
            'stroypodryad_metal' => ['🏗 Услуги и свободные бригады СТРОЙПОДРЯД 🏗 Услуги: ИП Новиков 🛠 Обработка металла, изготовление металлоконструкций. Чертежи КМД, проектирование.'],
            'stroypodryad_roof' => ['🏗 Услуги и свободные бригады СТРОЙПОДРЯД 🏗 Услуги: ООО ПРЕВОСХОДСТВО 🛠 Устройство кровельных покрытий. Чертежи КМ по запросу.'],
            'stroypodryad_hydro' => ['🏗 Услуги и свободные бригады СТРОЙПОДРЯД 🏗 Услуги: ООО "Инъек Аква" 🛠 Инъекционная гидроизоляция. Чертежи КЖ.'],
            'monolith_full_cycle' => ['🏗 Монолитные работы | ООО «ЗКРК» Выполняем полный цикл монолитных работ на объектах Санкт-Петербурга. Чертежи КЖ от заказчика.'],
            'metal_processing' => ['ООО ССТ выполнит металлообработку и изготовления металлоконструкций. Москва, от 800 руб/м2'],
            'roofing_priced' => ['Выполняем кровельные работы под ключ. 1200 руб/м2, выезд по МО'],
            'monolith_offer' => ['Бригада монолитчиков. Монолитные работы, опалубка, арматура. Ищем объекты'],
            'waterproofing' => ['Гидроизоляция фундамента и кровли. Работаем по договору, гарантия'],
        ];
    }

    public function test_priced_field_offers_not_flagged_as_gig_bundle(): void
    {
        $text = 'Выполняем кровельные работы. 1200 руб/м2, Москва, объём 80 м2, выезд завтра';
        $reasons = $this->signals->reasons($text);

        $this->assertNotContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_GIG_SPECIFICATION_BUNDLE,
            $reasons
        );
        $this->assertSame([], array_intersect(
            $reasons,
            CatalogPublicationBuilderNonServiceSignals::pipelineHardBlockReasonCodes()
        ));
    }

    public static function spamOrLowLexicalSamples(): array
    {
        $emojiWall = str_repeat('🤍', 18).' '.str_repeat('💫', 12).' https://t.me/stroitel_arhitector';

        return [
            'emoji_wall_with_link' => [$emojiWall],
            'latin_keyboard_mash' => ['mghtuyguuiiu iuhuklikklkjjkyh hiuhoiho kiioioo gfhjgdfjdfgjhd df dgj dgh jgd jg jgdjdghf jdgfh jdgf j'],
        ];
    }

    public static function performerOfferOrJobSeekerSamples(): array
    {
        return [
            'bim resume' => ['#ищуработу Добрый день ищу работу Bim-manager или подработку перевод в 3д revit моё портф'],
            'student resume' => ['#удаленно #резюме #услуга #самозанятость Добрый день! Меня зовут Алексей. Я студент архитектуры'],
            'revit subcontract' => ['#резюме #удаленно Добрый день! Меня зовут Эдуард. Работаю в Revit 23. Ищу подработку по сопровождению'],
            'finisher seeking gig' => ['Отделочник ищет подработку, пишите в лс'],
            'daily pay seeker' => ['День добрый всем. Ищу подработку с ежедневной оплатой. С инструментом знаком. Есть опыт'],
            'electrician seeking work' => ['Добрый день, ищу работу,подработку электрик, оплата ежедневно.89771978062.'],
            'brigade offers ceilings' => ['Бригада отделочников от 5-25 человек(РФ) предлагает монтаж: подвесных потолков Armstrong'],
            'crew offers labor' => ['⭐️Мы предлагаем услуги разнорабочих для работы на различных объектах. -РАЗНОРАБОЧИЕ -МАЛЯРЫ'],
            'crew seeks customer' => ['предоставляем услуги (ищем работу) в Москве. В команде: мужчины до 50–100 человек'],
            'take finishing volume' => ['Возьмём объёмы по внутренней отделке помещений, бригада мастеров(2-10 человек) РФ с большим опытом'],
            'snow removal pitch' => ['❄️ Уборка снега в Москве ❄️ Уважаемые заказчики! Если у вас есть работа по очистке снега — пишите'],
            'electricians seek orders' => ['Бригада электромонтажников, ищем работу. Казань, Республика Татарстан, Москва. Ищем заказы'],
            'night crew seeks employer' => ['Ночь есть 6 человек разнорабочий работаем только с ежедневной оплатой у кого есть работа напишите'],
            'decorative plaster' => ['Добрый день! Меня зовут Роман. Занимаюсь нанесением декоративной штукатурки любой сложности'],
            'restoration crew' => ['Здравствуйте. Возьмём объём работ по реставрации. В команде: -лепщики реставраторы гипсовые формы'],
            'pair seeking gig' => ['Нас двое,гражданство РФ,очень нужна подработка на завтра,руки растут откуда надо,умеем много'],
            'laborers available' => ['Есть разнорабочие мужчины: демонтаж Подъем материала Уборка территории Помощь мастеру'],
            'ac installer pitch' => ['Кому требуется мастер по монтажу кондицианеров пишите!'],
            'urgent worker pitch' => ['Коллеги, если вдруг срочно нужен человек на объект и нет времени на долгие поиски — напишите'],
            'seeking daily pay job' => ['Нужна работа с ежедневной оплатой От 5т 2-3 человека будут'],
            'small brigade availability' => ['Добрый вечер. Бригада монтажников/разнорабочих 4-5 человек. Русские, на авто,инструмент свой'],
            'brigades will do any work' => ['Бригады выполнят любые виды строительных работ,есть организация работает по ИП или наличные'],
            'movers crew' => ['ГPУЗЧИKИ/ПОДСOБНЫE/XЕЛПЕРЫ Оперативная Бригада приедет быстро в срок. Выполнит любые физические работы'],
            'mechanized plaster crews' => ['Механезированная штукатурка стен. Семь бригад с большим опытом работы. Бригады по 6- 8 человек'],
            'restoration offer' => ['Здравствуйте! Выполним работу по реставрации/новоделу декора: - лепка -штукатурные тяги -м'],
            'our brigade headcount offer' => ['Наша бригада из 5 человек делаем кладку газоблока, звоните, работаем по договору'],
        ];
    }

    public static function customerHiringSamples(): array
    {
        return [
            'mass hire' => ['Требуются: Моляры. Бригада 10-15 человек. Аванс на 3й день.'],
            'helper murino' => ['Требуется помощник - строитель (самостоятельный и без выхлопа) Оплата из расчета 500 руб./час. Работа по 4 часа 3 раза в неделю.'],
            'gig slot' => ['Есть подработка Кому интересно пишите в лс! Все детали расскажу'],
            'need crew tomorrow' => ['Нужна на завтра подработка от 4000'],
            'need drywall crew' => ['Нужна бригада , для возведения потолка и перегородок из ГКЛ. Проект есть , для ознакомления'],
            'need helper on site' => ['Нужен помощник на строительный объект в Лосино-Петровском. 4000₽ за 10 часовую смену.'],
            'demolition telegram' => ['Еще одного С завтрашнего дня К 9:00 2 человека (трезвые , РФ) Каменный остров Сбивать штукатурку перфоратором https://t.me/mobilepersonnel'],
            'need one person digit' => [
                'Всем добрый вечер. Мастер универсал с умением делать сантехнику, электрику. Нужен 1 человек, бригадам звонить смысла нет. Выходить можно завтра!',
            ],
            'tilesetter emoji header' => [
                "🍫Требуется плиточник!\n1. Устройство Плитки пол 20*120 20м2\n2. Устройство Плитки стен 60*60 , 120*20 25м2\n₽ 100т.\n📍Москва, Троицкий административный округ.",
            ],
            'subcontractor tender ip only' => [
                "Требуется подрядчик на ремонт кровли\n82 000 700\nАванс 30%\nТОЛЬКО ИП И ООО\nЧАСТНЫХ ЛИЦ ПРОСЬБА НЕ БЕСПОКОИТЬ",
            ],
            'who does facade volume brigade' => [
                'Кто занимается фасадом.Есть хорооиц объем,нормальные цены.Желательно сразу бригада из 8 человек.С жильём решим.',
            ],
            'masons day pay piecework' => [
                "КАМЕНЩИКИ\nГазоблок 75мм-150м 2-700₽\nОблицовочный кирпич-15 м2-2600₽\nЛен.Обл\nРасчет сразу день в день за проделанный кусок работы",
            ],
            'need in middle of text' => ['Здравствуйте. Квартира в Мурино, пол 20 кв.м. Завтра нужно залить стяжку, оплата на месте'],
            'handyman customer' => ['Муж на час нужен завтра, Мурино, 3 часа, оплата 700 р/час'],
            'partial repair for ip' => ['Частичный ремонт коммерческого помещения Для ИП/самозанятых!!!! По полу 60м2 Территориально Москва'],
            'demolition citizens only' => ['Демонтаж штукатурки и паркета в Туле. 400 р за м2. Только граждане РФ, славяне. Проживание'],
            'windows installers earn' => ['Монтажникам пвх окон — отличный заработок! . Объект находится - Москва, Бирюлево Опыт обязателен'],
            'mason needed' => ['Здравствуйте. Требуется каменьщик на возведение облицовочной кладки в КП солнечный берег.'],
        ];
    }

    #[DataProvider('selfOfferPerformerAdSamples')]
    public function test_performer_ads_with_self_offer_are_not_blocked(string $text): void
    {
        $this->assertSame([], $this->signals->reasons($text), mb_substr($text, 0, 80));
        $this->assertTrue($this->signals->looksLikeSelfOffer($text));
    }

    public static function selfOfferPerformerAdSamples(): array
    {
        return [
            'brigade_arrived' => ['Приехала бригада 4 человека проверенные, из Беларуси сегодня, маляры и разнорабочие с бригадиром'],
            'brigade_free_ventilation' => ['Освободилась бригада на вентиляцию. Если есть объем, званите на номер 8 (905) 448-70-99.'],
            'brigade_universal_looking' => ['Бригада универсалов ищем объемы по общестрою Укладка плитки Штукатурка Декоративная штукатурка'],
            'brigade_painters' => ['Здравствуйте! Бригада маляров, рассмотрит объём работ по шпаклёвке, покраске в Москве.'],
            'labor_supply_need_word' => ['🔧 Предоставляем рабочих на любые объекты!Нужны надежные разнорабочие, электрики или монтажники? Звоните'],
            'labor_supply_helpers' => ['Разнорабочие/Подсобники/Демонтажники - на ваши объекты. Все ребята молодые, физически способные. Смена 3500 руб'],
            'labor_supply_extra' => ['👋 Добрый день! Если на объект нужны дополнительные рабочие — можем предоставить разнорабочих. 3500 руб'],
            'direct_orders_monolith' => ['Ищу прямые заказы в Москве и моск обл 🔹 Монолит — фундаменты, стены, колонны, перекрытия'],
            'real_brigade_masons_take_volume' => ['Бригада профессиональных каменщиков возьмут объем работ . Оплата по договоренности'],
            'real_foreman_own_brigade' => ['Добрый вечер! прораб со своей бригадой. готовы выполнять ремонт квартир, коттеджей с демонтажем'],
            'real_electro_we_take' => ['Мы профессионалы, берём любую Электромонтажные работы с нуля и сдаём "Под ключ" .'],
            'real_demolition_question_hook' => ['🚀 Нужен демонтаж? Мы здесь, чтобы помочь! 🚀 ✅ Быстрый и качественный демонтаж ✅ Вывоз мусора'],
            'real_restoration_team' => ['Доброго дня! Команда возьмёт объём работ по реставрации: лепка, изготовка, отливка, монтаж'],
            'real_labor_supply_slavs' => ['Бригада предоставляет услуги разнорабочих-подсобников(все славяне РФ и РБ) по Москве и Мос обл'],
            'real_brigade_takes_volume_paving' => ['Доброго времени суток. Берём объем работы. БРУСЧАТКА ГРАНИТ БОРДЮР. Опытная бригада. Тел 8'],
            'real_slavs_brigade_looks_objects' => ['Бригада славян строителей ищет объекты под ключ в Москве и МО под ключ. Фирма!'],
            'real_we_take_repair' => ['Возьмëм ремонт квартиры под ключ🔑. Славяне. Москва или ближнее Подмосковье. Весь инструмент свой'],
            'real_brigade_rf_accept' => ['💬 БРИГАДА РФ #МОСКВА/МО ⚠️ПРИМЕМ В РАБОТУ; РАССМОТРИМ ОФИСЫ И КВАРТИРЫ Виды работ: - Потолки'],
            'real_screed_question_hook' => ['Нужна качественная стяжка или пол? Мы сделаем идеально! 🛠🧊 🔸 Полусухая стяжка 🔸 Наливной пол'],
            'real_facade_look_volume' => ['Фасдчики с РФ паспортами Ищут объем по мокрому фасаду, можем работать по безналу через ип,'],
            'real_i_can_offer_bathroom' => ['Могу предложить сан узел под ключ. Вторичная квартира ( нужно будет собрать сан.тех кабину'],
            'real_private_master_painting' => ['Безвоздушная покраска любой сложности от 🔥180р за м2‼️ Я Частный мастер.( ИП. Самозанятый)'],
            'real_house_help_brigade' => ['👋 Нужна помощь по дому или участку? Есть бригада! Сделаем: демонтаж, уборку, погрузку, землю'],
            'real_brigade_ready_to_take' => ['Приветствуем будущих новоселов! Слаженная бригада из 8 мастеров готова взять на себя ремонт'],
            'real_contractor_org_takes' => ['Берём на подряд до 100 млн ₽: общестрой, инженерные сети, снос Мы — подрядная организация'],
            'real_contractor_org_experience' => ['Мы — подрядная организация с опытом выполнения строительных и инженерных работ. Готовы взять'],
            'real_org_ready_podryad' => ['Организация с опытом выполнения строительных и инженерных работ. Готова взять на подряд объекты'],
            'real_equipment_rent' => ['МОСКВА, сдадим в аренду спецтехнику. Минимальное количество смены 10 ч, можем работать круглосуточно'],
            'real_excavator_rent' => ['АРЕНДА ЭКСКАВАТОРА ПОГРУЗЧИКА CASE 570 ST, ЕСТЬ ГИДРОМОЛОТ. ✅ Аренда длительная ✅ Аренда посуточная'],            'electro_podbor_personala' => ['⚡ Электромонтажные работы под ключ г.Москва| Монтаж ЭОМ, СКС, СКУД Добрый день! Ищете надежного подрядчика? Выполняем монтаж, свои бригады, подбор персонала под объект. Гарантия на работы'],
            'handyman performer' => ['🔧 Муж на час в Краснодаре Приезжаю сегодня. Решаю за 1 визит. Без нервов и переплат'],
            'measure works performer' => ['‼️ Выполнение обмерных работ. Качественно. Быстро! Москва и Московская область. Гарантия, звоните'],
            'metal_by_drawings' => ['Изготовим металлоконструкции по чертежам; разработка км,кмд ; Анкерные корзины, закладные;'],
            'stroypodryad_metal' => ['🏗 Услуги и свободные бригады СТРОЙПОДРЯД 🏗 Услуги: ИП Новиков 🛠 Обработка металла, изготовление металлоконструкций. Чертежи КМД, проектирование.'],
            'stroypodryad_roof' => ['🏗 Услуги и свободные бригады СТРОЙПОДРЯД 🏗 Услуги: ООО ПРЕВОСХОДСТВО 🛠 Устройство кровельных покрытий. Чертежи КМ по запросу.'],
            'stroypodryad_hydro' => ['🏗 Услуги и свободные бригады СТРОЙПОДРЯД 🏗 Услуги: ООО "Инъек Аква" 🛠 Инъекционная гидроизоляция. Чертежи КЖ.'],
            'monolith_full_cycle' => ['🏗 Монолитные работы | ООО «ЗКРК» Выполняем полный цикл монолитных работ на объектах Санкт-Петербурга. Чертежи КЖ от заказчика.'],
        ];
    }

    public function test_price_list_without_need_words_is_not_red_flag(): void
    {
        $text = 'Казань. Монтаж сайдинга металл 400₽ за м2, монтаж ламелей 150. Пишите в лс';
        $this->assertNotContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_HIRING,
            $this->signals->reasons($text)
        );
    }

    #[DataProvider('customerOrderAnyReasonSamples')]
    public function test_customer_order_has_blocking_reason_and_is_not_self_offer(string $text): void
    {
        $this->assertNotSame([], $this->signals->reasons($text), 'Заказ/найм должен иметь причину: '.mb_substr($text, 0, 80));
        $this->assertFalse($this->signals->looksLikeSelfOffer($text));
    }

    public static function customerOrderAnyReasonSamples(): array
    {
        return [
            'customer_looking_for_brigade' => ['Ищу бригаду на объект. Нужно сделать стяжку, объем работ 80 м2'],
            'real_need_roofer' => ['Добрый день Нужен кровельщик сделать примыкания двух дымоходов и смонтировать колпаки'],
            'real_need_finisher' => ['Нужен отделочник Плинтус , шпаклевка откосов , подклейка обоев За подробностями в лс +79990000000'],
            'real_need_universal_brigade' => ['Здравствуйте! Нужна ответственная универсальная бригада: Работа будет в отеле 600 номеров.'],
            'real_volume_for_ip' => ['Добрый день Объём для ИП Отделка , Электрика, (полы топинг ) Подробнее в л/с (Опыт работы'],
            'real_need_painters_volume' => ['Асаламу алейкум нужны маляри объем большой цена хорошая позвоните все обесню 89045959660'],            'gig_banner' => ['Приглашаю натянуть и закрепить праздничный баннер на сцене, расчитаемся на месте в размере 4500 руб'],
            'gig_tumba' => ['Купили новую тумбу под раковину, все комплектующие уже в наличии. Собрать и установить 5 800 ₽'],
            'gig_dacha' => ['Здравствуйте. Требуется помощь с подготовкой дачи к зиме. Убрать садовую мебель, сложить инструменты и закрыть теплицу. Предлагаю 6500 руб + обед'],
            'gig_move_furniture' => ['8000 за то, чтобы переставить тумбы и небольшие столы. Все действия покажем на месте. Подробности — в личные сообщения.'],
            'gig_carpet' => ['Ковер постелить и подогнать 3500'],
            'gig_washing_machine' => ['Подключить бытовой прибор (стиральная машина) за пару часов 3500р'],
            'gig_labor_table' => ["Исходные данные: стойки из уголка 40×40×2, 710 шт. Грузовой лифт отсутствует, спуск вручную с 6-го этажа. Трудозатраты 5,2\nзавтра с 08-13 надо сделать цена 15 тысяч\nможно повернее спустить в низ с крыши"],
            'need wall and door' => ['Нужно возвести стену и установить дверь , предлагайте цену Спб Черная речка'],
            'have such volume' => ['Всем привет ,есть вот такой объем работ,пока тепло надо сделать, начинать можно со среды'],
            'need screed balcony' => ['Привет! Нужно сделать СТЯЖКУ БАЛКОНА. Фронт работ: срубить существующую стяжку'],
            'plaster rate with tools' => ['Ас салам алейкум. ШТУКАТУРКА 3000м2 700р м2 на ИП по договору (650р наличка) Инструменты и расходники даю все'],
            'tile order' => ['СПб, Шушары Требуется сделать монтаж плитки санузел, 23м2. 2500р/м2, заусовка и отверстия'],
            'arch opening' => ['Нужно сделать арочный проём в монолитной стене. Размер: высота 2400мм Ширина 2000мм'],
        ];
    }

    #[DataProvider('selfOfferWithNeedWordSamples')]
    public function test_self_offer_with_neutral_need_phrase_is_not_hiring(string $text): void
    {
        $this->assertNotContains(
            CatalogPublicationBuilderNonServiceSignals::REASON_HIRING,
            $this->signals->reasons($text),
            'Исполнитель с «если нужно» не найм: '.mb_substr($text, 0, 80)
        );
        $this->assertTrue($this->signals->looksLikeSelfOffer($text));
    }

    public static function selfOfferWithNeedWordSamples(): array
    {
        return [
            'if needed call' => ['Выполняем кровельные работы под ключ, 1200 руб/м2. Если нужно — звоните, выезд бесплатно'],
            'who needs' => ['Бригада монолитчиков предлагает услуги. Кому нужен монолит — пишите в лс'],
            'metal self offer' => ['ООО ССТ выполнит металлообработку и изготовления металлоконструкций. Если надо — выезд замерщика'],
            'waterproof offer' => ['Делаем гидроизоляцию фундаментов и кровель, гарантия 5 лет. При необходимости приедем на замер'],
        ];
    }

    public function test_bare_field_words_are_not_self_offer(): void
    {
        foreach ([
            'ШТУКАТУРКА 3000м2 700р м2 на ИП по договору. Инструменты даю',
            'Кладка пеноблока метро Солнцево гаражи. Газобетонный блок 600 м2 650 ₽ за м2',
            'Нужно сделать арочный проём в монолитной стене. Размер 2400мм',
        ] as $text) {
            $this->assertFalse($this->signals->looksLikeSelfOffer($text), $text);
        }
    }

    #[DataProvider('customerCompactOrderSamples')]
    public function test_customer_compact_orders_detected(string $text, string $expectedReason): void
    {
        $reasons = $this->signals->reasons($text);

        $this->assertContains($expectedReason, $reasons, 'Ожидался сигнал '.$expectedReason);
    }

    public static function customerCompactOrderSamples(): array
    {
        return [
            'malyar_fix_layers' => [
                <<<'TXT'
12.05.2026
Всем добрый вечер.
!!СРОЧНО!!
Мастер маляр на шпатлевку
Нужно под покраску исправить два финишных слоя, объем 100м2.
Стоимость: так как переделка, понимаю что это сложнее, цена от вас!
Фото по запросу!
Выходить нужно завтра!
89167258199 - Леонид
TXT,
                CatalogPublicationBuilderNonServiceSignals::REASON_CUSTOMER_SHORT,
            ],
            'gazoblock_unit_price' => [
                <<<'TXT'
14.03.2026
Укладка Газоблока 75 мм
600 м 2 -650 ₽ за м 2
TXT,
                CatalogPublicationBuilderNonServiceSignals::REASON_COMPACT_UNIT_PRICE_WORK_ORDER,
            ],
        ];
    }
}
