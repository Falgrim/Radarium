<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Консервативные текстовые эвристики для строителей (Builder):
 * снижают авто-публикацию в каталог, если пост похож на найм или короткий заказ без самопрезентации исполнителя.
 *
 * Дополнительно: «контракт объявления о подработке» — одновременно упоминание условий оплаты,
 * числового объёма работ и места или срока (типичный заказ/смена, не карточка исполнителя).
 *
 * Плюс жёсткий отсев «визуального мусора»: эмодзи-стены, почти нет кириллицы, латинский клавиатурный мусор —
 * в одной логике с Pass 1 / Pass 2 промптами (см. config/builder_ai_pipeline.php).
 */
final class CatalogPublicationBuilderNonServiceSignals
{
    public const REASON_HIRING = 'post_text_hiring_or_staffing_signal';

    public const REASON_CUSTOMER_SHORT = 'post_text_customer_request_without_offer';

    public const REASON_GIG_SPECIFICATION_BUNDLE = 'post_text_gig_payment_volume_place_or_date';

    /** Короткий заказ: вид работ + объём + ставка за м² без самопрезентации исполнителя. */
    public const REASON_COMPACT_UNIT_PRICE_WORK_ORDER = 'post_text_compact_unit_price_work_order';

    /** Спам, эмодзи-флуд или недостаточно русских букв для карточки исполнителя. */
    public const REASON_SPAM_OR_LOW_LEXICAL_SIGNAL = 'post_text_spam_or_low_lexical_signal';

    /** Проектирование, визуализация, веб-дизайн, чертёж Revit/BIM — не полевые строительные работы. */
    public const REASON_NON_FIELD_CONSTRUCTION = 'post_text_non_field_construction_service';

    /** Сборка мебели и прочий оффтоп вне каталога builders (не переносим в проектировщики). */
    public const REASON_OUT_OF_BUILDER_SCOPE = 'post_text_out_of_builder_scope';

    /**
     * Причины, при которых пайплайн обрывается до создания Builder (как при найме).
     *
     * @return list<string>
     */
    public static function pipelineHardBlockReasonCodes(): array
    {
        return [
            self::REASON_HIRING,
            self::REASON_SPAM_OR_LOW_LEXICAL_SIGNAL,
            self::REASON_NON_FIELD_CONSTRUCTION,
            self::REASON_OUT_OF_BUILDER_SCOPE,
        ];
    }

    /**
     * Текст относится к проектированию/визуализации/веб-дизайну — перенаправить в каталог проектировщиков.
     */
    public function shouldRedirectToSpecialist(string $postText): bool
    {
        return in_array(self::REASON_NON_FIELD_CONSTRUCTION, $this->reasons($postText), true);
    }

    /**
     * @return list<string> коды причин (пусто — эвристики не сработали)
     */
    public function reasons(string $postText): array
    {
        $this->lastMatch = null;
        $text = $this->normalizeForMatch(mb_strtolower(trim($postText)));
        if ($text === '') {
            return [];
        }

        if ($this->matchesSpamOrLowLexicalSignal($postText)) {
            return [self::REASON_SPAM_OR_LOW_LEXICAL_SIGNAL];
        }

        if ($this->matchesFurnitureAssemblyOutOfScope($text)) {
            return [self::REASON_OUT_OF_BUILDER_SCOPE];
        }

        if ($this->matchesNonFieldConstructionService($postText, $text)) {
            return [self::REASON_NON_FIELD_CONSTRUCTION];
        }

        if ($this->matchesHiringOrStaffing($text)) {
            return [self::REASON_HIRING];
        }

        if ($this->matchesShortCustomerRequestWithoutPerformer($postText, $text)) {
            return [self::REASON_CUSTOMER_SHORT];
        }

        if ($this->matchesGigSpecificationBundle($text)) {
            return [self::REASON_GIG_SPECIFICATION_BUNDLE];
        }

        if ($this->matchesCompactUnitPriceWorkOrder($postText, $text)) {
            return [self::REASON_COMPACT_UNIT_PRICE_WORK_ORDER];
        }

        if ($this->matchesSingleFeeGigOrder($postText, $text)) {
            return [self::REASON_CUSTOMER_SHORT];
        }

        // «Нужно / надо / требуется / есть объём / муж на час / ставка за м²» без самопрезентации исполнителя — найм.
        if ($this->matchesCustomerHiringRedFlags($text) && ! $this->hasSelfOfferEvidence($text)) {
            return [self::REASON_HIRING];
        }

        return [];
    }

    /**
     * Автор сам предлагает услугу / ищет заказ (положительный признак исполнителя).
     * Слова про вид работ («штукатурка», «кладка», «монтаж») исполнителя не доказывают — их пишет и заказчик.
     */
    public function looksLikeSelfOffer(string $postText): bool
    {
        $text = $this->normalizeForMatch(mb_strtolower(trim($postText)));

        return $text !== '' && $this->hasSelfOfferEvidence($text);
    }

    private function hasSelfOfferEvidence(string $lower): bool
    {
        return $this->hasPerformerOfferMarkers($lower) || $this->looksLikePerformerOfferOrJobSeeker($lower);
    }

    /**
     * Красные флаги заказчика/найма: слово «нужно» где угодно в тексте (кроме «если нужно», «кому нужен»),
     * «есть объём», «муж на час», условия найма и ставка за единицу объёма.
     */
    private function matchesCustomerHiringRedFlags(string $lower): bool
    {
        // Нейтральные обороты исполнителей: «если нужно — звоните», «кому нужен монтаж», «по необходимости».
        $t = preg_replace(
            [
                '/\bесли\s+(?:\S+\s+){0,3}?(?:нуж(?:ен|н\w*)|надо)/u',
                '/\bкогда\s+(?:\S+\s+){0,2}?(?:нуж(?:ен|н\w*)|надо)/u',
                '/\bкому\s+(?:\S+\s+){0,2}?(?:нуж(?:ен|н\w*)|требу\w*)/u',
                '/\b(?:всё|все|что|чем|как)\s+(?:вам\s+)?(?:нуж(?:ен|н\w*)|надо)/u',
                '/\bвсе\s+что\s+нуж(?:ен|н\w*)/u',
                // Вопрос-зацепка исполнителя: «Нужен демонтаж? Мы здесь», «Нужна стяжка? Мы сделаем».
                '/\bнуж(?:ен|н\w*)[^.!?\n]{0,60}\?/u',
                '/\bне\s+(?:надо|нужно)\s+искать/u',
                '/\?\s*и\s+нуж(?:ен|н\w*)/u',
                // «возьмут/ищем/рассмотрим объём работ» — исполнитель ищет заказ.
                '/\b(?:возьм\w*|берем|берём|рассмотр\w*|ищ\w*)\s+(?:\S+\s+){0,2}объ[её]м\w*(?:\s+работ\w*)?/u',
                // «Муж на час: мелкий ремонт», «Я (мастер универсал), муж на час» — самопрезентация.
                '/^\W*муж\s+на\s+час\s*[:\-!]/u',
                '/\bя\s+[^.\n]{0,40}муж\s+на\s+час/u',
            ],
            ' ',
            $lower
        ) ?? $lower;

        $patterns = [
            '/\b(?:нужно|нужен|нужна|нужны|надо)\b/u',
            '/\b(?<!кому\s)требу(?:ется|ются|ем|ю)\b/u',
            '/\bесть\s+(?:вот\s+)?(?:такой\s+|небольшой\s+|большой\s+)?объ[её]м/u',
            '/\bобъ[её]м\s+работ/u',
            '/\bфронт\s+работ/u',
            '/\bмуж\s+на\s+час\b/u',
            '/\bпредлагайте\s+(?:свою\s+)?цену/u',
            '/\bдля\s+ип\b|\bсамозанят/u',
            '/\bтолько\s+граждан/u',
            '/(?:\bтолько|\bнужн\w+|\bтребу\w+|\bищем|\bдля)\s+(?:\S+\s+){0,2}славян/u',
            '/\bпроживани[ея]\b/u',
            '/\b(?:инструмент\w*|расходник\w*|материал\w*)\s+(?:даю|даем|даём|выда\w*|предоставля\w*)/u',
            '/\bоплата\s+(?:каждые|ежедневн|по\s+факту|за\s+смену|раз\s+в)/u',
            '/\bотличный\s+заработок|\bзаработок\b/u',
            '/\bопыт\s+обязателен/u',
            // Ставка ₽/м² и «объект находится» — не красный флаг: так пишут и прайсы исполнителей.
        ];

        return $this->firstMatch($patterns, $t, 'red_flag');
    }

    /** Какое правило найма сработало последним (для диагностики `--explain`). */
    public function lastMatch(): ?string
    {
        return $this->lastMatch;
    }

    private ?string $lastMatch = null;

    /**
     * @param  list<string>  $patterns
     */
    private function firstMatch(array $patterns, string $text, string $tag): bool
    {
        foreach ($patterns as $re) {
            if (preg_match($re, $text) === 1) {
                $this->lastMatch = $tag.': '.$re;

                return true;
            }
        }

        return false;
    }

    /**
     * Приводим типографские символы и невидимые пробелы — иначе \b и якоря могут не сработать.
     */
    private function normalizeForMatch(string $lowercased): string
    {
        $t = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $lowercased) ?? $lowercased;

        $t = str_replace(
            ['：', '－', '—', '–', '«', '»', '„', '“'],
            [':', '-', '-', '-', '«', '»', '"', '"'],
            $t
        );

        $t = str_replace(["\xC2\xA0", "\xE2\x80\xAF"], ' ', $t);

        $t = str_replace(['ё', 'ë'], 'е', $t);

        // Смайлы/символы сразу перед кириллицей: «🍫Требуется» — \b перед «требуется» не срабатывает
        $t = preg_replace('/([\p{So}\p{Sk}])(?=[\p{Cyrillic}])/u', '$1 ', $t) ?? $t;
        // Только горизонтальные пробелы: переносы строк нужны для эвристик «одно слово — топоним» в строке
        $t = preg_replace('/\R/u', "\n", $t) ?? $t;
        $t = preg_replace('/\n{2,}/u', "\n", $t) ?? $t;
        $t = preg_replace('/\h+/u', ' ', $t) ?? $t;

        return trim($t);
    }

    /**
     * Услуги проектировщиков, визуализаторов, веб/UI-дизайнеров — не полевые бригады.
     * Явный офис/веб/чертёж режем до «полевого» short-circuit: иначе «сайт для мастеров по ремонту»
     * и «дизайн, как будет выглядеть ремонт» утекают на витрину.
     */
    private function matchesNonFieldConstructionService(string $original, string $lower): bool
    {
        // Сайты / визуал / коллажи — режем всегда, даже при слове «ремонт» в тексте.
        if ($this->matchesExplicitOfficeOrDigitalService($lower)) {
            return true;
        }

        // Чертежи КМ/КМД/КЖ режем, если нет явного производства: «изготовим металлоконструкции по чертежам»,
        // «обработка металла», кровельные, гидроизоляция, монолитные работы — это полевой исполнитель.
        if ($this->matchesDraftingServiceOffer($lower) && ! $this->mentionsFieldProduction($lower)) {
            return true;
        }

        // «#Revit#Монолит любой сложности» — BIM-проектировщик, слово «монолит» тут про конструкции в модели.
        if (preg_match('/#\s*(?:revit|ревит|bim|archicad|архикад|autocad)/u', $lower) === 1
            && ! $this->mentionsFieldProduction($lower)) {
            return true;
        }

        if ($this->looksLikeFieldConstructionPerformer($lower)) {
            return false;
        }

        if ($this->matchesExplicitDesignOfficeRole($lower)) {
            return true;
        }

        if ($this->matchesDesignProjectWithoutFieldExecution($lower)) {
            return true;
        }

        if ($this->matchesProjectDesignTeamOffer($lower)) {
            return true;
        }

        if ($this->matchesRevitBimOfficeDrafting($lower)) {
            return true;
        }

        return false;
    }

    /**
     * Сайт / визуал / чертёж / планировки — вне builders даже при слове «ремонт» в тексте.
     */
    private function matchesExplicitOfficeOrDigitalService(string $lower): bool
    {
        $patterns = [
            '/\b(?:создам|разработаю|сверстаю|сделаю)\b.{0,48}\b(?:сайт|лендинг|интернет[-\s]магазин)\b/u',
            '/\bделаю\s+сайты\b/u',
            '/\bсайт\s+для\s+мастер/u',
            '/\b(?:ux\s*\/\s*ui|ui\s*\/\s*ux|uxui)\b/u',
            '/\b(?:веб|web)[-\s]?дизайн/u',
            '/\bдизайнер[-\s]?визуализатор\b/u',
            '/\b(?:я|мы)\s+.{0,24}#?визуализатор\b/u',
            '/\b#визуализатор\b/u',
            '/\bконцептуальн\w*\s+дизайн\b/u',
            '/\b(?:3d|3\s*d)\s*[-\s]?визуализ/u',
            '/\bпланировк\w*.{0,48}коллаж/u',
            '/\bколлаж\w*.{0,48}планировк/u',
            '/\bрабоч\w*\s+документаци\w*.{0,64}(?:планировк|коллаж|дизайн[-\s]?проект)\b/u',
            '/\bнаписан\w*\s+план/u',
        ];

        foreach ($patterns as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Предложение чертежей/расчётов (КМ, КМД, КЖ, Lira…) — офисная работа.
     */
    private function matchesDraftingServiceOffer(string $lower): bool
    {
        $patterns = [
            '/\b(?:разработк\w*|выполнен\w*|услуг\w*)\s+чертеж/u',
            '/\bчертеж\w*.{0,64}\b(?:кмд?|кж|ар|кр)\b/u',
            '/\b(?:км|кмд|кж|ар|кр)\b.{0,64}\bчертеж/u',
            '/#чертежник\b/u',
            '/\bчертежник\b/u',
            '/\b(?:lira\s*sapr|pkpm|yjk)\b/u',
        ];

        foreach ($patterns as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Явное производство/монтаж на объекте: пост про чертежи с таким контекстом — не офисный.
     * Узкий список (не «монтажные схемы» и не «металлоконструкции» вообще — их пишут и чертёжники).
     */
    private function mentionsFieldProduction(string $lower): bool
    {
        return preg_match(
            '/\b(?:изготов(?:им|ляем|ляю|авливаем|авливаю)|обработк\w*\s+металл|'.
            'устройств\w*\s+(?:кровл|фундамент|покрыт|гидроизол|стяжк|пол|фасад)|'.
            'кровельн|гидроизол|инъекцион|монолитн\w*\s+работ|полный\s+цикл|свободн\w+\s+бригад|'.
            'выполня(?:ем|ю)\s+(?:\S+\s+){0,3}?(?:монтаж|кровел|монолит|гидроизол|сварк|ремонт|отделк))/u',
            $lower
        ) === 1;
    }

    /**
     * Сборка/заказ мебели без строй-отделки — не витрина builders.
     */
    private function matchesFurnitureAssemblyOutOfScope(string $lower): bool
    {
        if ($this->mentionsCoreConstructionTrade($lower)) {
            return false;
        }

        $patterns = [
            '/\bсборк\w*\s+мебел/u',
            '/\bсобрать\s+мебель\b/u',
            '/\bподсобить\s+со\s+сборкой\s+мебел/u',
            '/\bмебель\s+на\s+заказ\b/u',
            '/\bзанима(?:ю|ем)ся\s+мебел/u',
            '/\bдела(?:ю|ем)\s+(?:кухн\w*|шкаф\w*).{0,32}(?:на\s+заказ|заказн)/u',
            '/\b(?:кухн\w*|шкаф\w*)\s+на\s+заказ\b/u',
        ];

        foreach ($patterns as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Целевые полевые работы витрины: ремонт / монтаж / отделка и смежные trades.
     */
    private function mentionsCoreConstructionTrade(string $lower): bool
    {
        return preg_match(
            '/\b(?:ремонт|отделк|отделочн|штукатур|плитк|плиточн|маляр|кровл|фасад|электр|сантех|'.
            'бетон|кладк|сварк|гипс(?:окартон)?|монолит|фундамент|демонтаж|стяжк|'.
            'бан[яиь]|саун|сруб|ангар|озеленен|геодез|бульдозер|погрузчик)\b/u',
            $lower
        ) === 1;
    }

    /**
     * Явная роль: визуализатор, UX/UI, веб-дизайнер, BIM-менеджер, архитектор-проектировщик.
     */
    private function matchesExplicitDesignOfficeRole(string $lower): bool
    {
        $patterns = [
            '/\b(?:ux\s*\/\s*ui|ui\s*\/\s*ux|uxui)\b/u',
            '/\b(?:ux|ui)\s*[-\s]?(?:\/\s*)?(?:ux|ui)?\s*дизайн/u',
            '/\b(?:веб|web)[-\s]?дизайн/u',
            '/\b#(?:вебдизайнер|сайты|tilda|тильда)\b/u',
            '/\bдизайнер\s+сайт/u',
            '/\b(?:создам|разработаю|сверстаю)\b.{0,48}\b(?:сайт|лендинг|интернет[-\s]магазин)\b/u',
            '/\b(?:лендинг|интернет[-\s]магазин)\b.{0,80}\b(?:тильд|tilda|tap\s*top|тап\s*топ)\b/u',
            '/\b#визуализатор\b/u',
            '/\b(?:3d|3\s*d)\s*[-\s]?визуализ/u',
            '/\b(?:я|мы)\s+.{0,24}#?визуализатор/u',
            '/\bвизуализатор\b/u',
            '/\bвизуализаци[яиею]\b/u',
            '/\b3ds\s*max\b/u',
            '/\b(?:corona|v[\-\s]?ray|lumion|twinmotion|enscape|sketchup|sketch\s*up)\b/u',
            '/\b(?:ракурс|круг\w*\s+правок)\b/u',
            '/\bbehance\.net\b/u',
            '/\b(?:тильд|tilda)\b/u',
            '/\bbim\s*[-\s]?менеджер\b/u',
            '/\bbim\s*[-\s]?разработчик\b/u',
            '/\b#bim[-\s]?разработчик\b/u',
            '/\b(?:инженер|специалист)[-\s]проектировщик\b/u',
            '/\bпроектировщик\b/u',
            '/\b(?:я|мы)\s+.{0,32}проектировщик/u',
            '/\b(?:ландшафтн\w*\s+дизайн|ландшафтн\w*\s+проект|ландшафтн\w*\s+архитект)/u',
            '/\b(?:графическ\w+|интерьерн\w+)\s+дизайн/u',
            '/\bдизайнер\s+интерьер/u',
            '/\b(?:архитектор|архитектурн\w*\s+бюро)\b/u',
            '/\b(?:занима(?:ю|ем)ся|специализиру(?:ю|ем)ся)\b.{0,56}\b(?:проектирован(?:ием|ие)|визуализ|дизайн[-\s]проект)/u',
            '/\b(?:архитектурно[-\s]строительн(?:ые|ой)\s+проект(?:ы|а|ов)?|проектирован(?:ие|ием)\s+(?:домов|коттедж|жилых))/u',
            '/\b(?:индивидуальное|эскизный)\s+проектирован/u',
            '/\b(?:проектиру(?:ю|ем)|разрабатыва(?:ю|ем)\s+проект)\b.{0,48}\b(?:дом|коттедж|инженерных\s+раздел)/u',
        ];

        foreach ($patterns as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Дизайн-проект / визуализация как основная услуга без полевого исполнения.
     */
    private function matchesDesignProjectWithoutFieldExecution(string $lower): bool
    {
        if ($this->mentionsFieldExecution($lower)) {
            return false;
        }

        $patterns = [
            '/\b(?:разрабатыва(?:ю|ем)|выполня(?:ю|ем)|предлага(?:ю|ем)|оказыва(?:ю|ем))\b.{0,72}\b(?:дизайн[-\s]проект|3d\s*визуализ)/u',
            '/\b(?:дизайн[-\s]проект|3d\s*визуализ)\b.{0,72}\b(?:планировк|расстановк|рендер|визуализ)/u',
            '/\b(?:дизайнер|дизайн)\s+интерьер/u',
        ];

        foreach ($patterns as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Команда проектировщиков / BIM-моделирование для экспертизы (МКА, IFC, разделы проекта).
     */
    private function matchesProjectDesignTeamOffer(string $lower): bool
    {
        if ($this->mentionsFieldExecution($lower)) {
            return false;
        }

        if (preg_match('/\b(?:команда|опытная\s+команда)\s+проектировщик/u', $lower) === 1) {
            return true;
        }

        if (preg_match('/\b(?:низко|высоко)полигональн/u', $lower) === 1
            && preg_match('/\b(?:мка|ifc|агр|проектиров|bim)\b/u', $lower) === 1) {
            return true;
        }

        if (preg_match('/\bifc\b.{0,24}\b(?:агр|agr)\b/u', $lower) === 1) {
            return true;
        }

        if ($this->countProjectDesignSectionAbbreviations($lower) >= 4
            && preg_match('/\b(?:раздел|проектиров|разработ(?:ка|аем)|команд[аы])\b/u', $lower) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Revit/BIM-чертёж дизайн-проектов (не полевой монтаж).
     */
    private function matchesRevitBimOfficeDrafting(string $lower): bool
    {
        if ($this->mentionsFieldExecution($lower)) {
            return false;
        }

        // #\w — без \b перед «#»: граница слова между пробелом и # не ставится.
        if (preg_match('/#(?:чертежник|revit|ревит|bim|дизайн)\b/u', $lower) === 1
            && preg_match('/(?:#услуга|#помогу)\b|\b(?:предлага(?:ю|ем)|предоставля(?:ю|ем)|разрабатыва(?:ю|ем))\b/u', $lower) === 1) {
            return true;
        }

        if (preg_match('/\b(?:revit|ревит|bim)\b/u', $lower) === 1
            && preg_match('/\b(?:чертежник|рабоч(?:ая|ую)\s+документаци|дизайн[-\s]проект)\b/u', $lower) === 1) {
            return true;
        }

        if (preg_match_all('/(?:#чертежник\b)|\b(?:revit|ревит|bim|autocad|архикад|чертежник)\b/u', $lower) >= 2) {
            return true;
        }

        return false;
    }

    private function mentionsFieldExecution(string $lower): bool
    {
        return preg_match(
            '/\b(?:бригада|бригады|мастера[-\s]универсал|мастер(?:а|-)?(?:универсал|ов|а)|'.
            'ремонт|отделк|штукатур|маляр|плиточник|каменщик|электрик|электромонтаж|сантехник|'.
            'монтажник|разнорабоч|гипсокартон|фасад|сварк|фундамент|демонтаж|'.
            'кладк|газоблок|пеноблок|под\s+ключ|объект\w*\s+под\s+ключ|'.
            'изготовлени(?:е|я)\s+металл|металлоконструкци|металлообработ|'.
            'монолит|гидроизол|кровельн|кровл[яиею]|'.
            'выполня(?:ем|ю|т)\b.{0,48}\b(?:ремонт|отделк|монтаж|квартир|объект\w*|фасад|кровл|штукатур|маляр|электр|сантех|демонтаж|кладк|под\s+ключ|бригад|монолит|гидроизол|металл)|'.
            'дела(?:ем|ю|ет)\b.{0,48}\b(?:ремонт|отделк|монтаж|квартир|объект\w*|фасад|кровл|штукатур|маляр|электр|сантех|демонтаж|кладк|монолит|гидроизол|металл)|'.
            'занима(?:ю|ем)ся\s+(?:ремонт|отделк|электромонтаж|сантех|монтаж|кровел|фасад|демонтаж|монолит|гидроизол|металл)|'.
            '(?:ищем|ищу)\s+(?:объект|заказ|работу).{0,40}(?:под\s+ключ|отделк|ремонт)|'.
            'устройство\s+фасада|кровельн(?:ые|ая)\s+работ|обработк\w*\s+металл)/u',
            $lower
        ) === 1;
    }

    private function looksLikeFieldConstructionPerformer(string $lower): bool
    {
        if ($this->mentionsFieldExecution($lower)) {
            return true;
        }

        $patterns = [
            '/\bбригада\b/u',
            '/\b(?:более|от)\s+\d{1,3}\s*\+?\s*(?:человек|рабоч|мастер)/u',
            '/\b\d{1,3}\s*\+?\s*человек/u',
            '/\b(?:в\s+)?поиск(?:е|ах)\s+(?:только\s+)?объект\w*\s+под\s+ключ/u',
            '/\b(?:готовы\s+)?рассмотреть\s+(?:ваши\s+)?предложения\s+по\s+ремонту/u',
            '/\b(?:сметчик|сметн(?:ое|ая|ую|ой))\b/u',
            '/\b(?:составлени(?:е|я)|разработ(?:ка|аем))\s+смет/u',
            '/\b(?:кс[-\s]?[23]|кс[-\s]?6)/u',
            '/\b(?:разработка|подготовка)\s+(?:ppr|пpr|пос|исполнительн)/u',
            '/\b(?:специалист|инженер)\s+пто\b/u',
            '/\b(?:обследован|строительн(?:ая|ой)\s+экспертиз|судебн(?:ая|ой)\s+стр)/u',
            '/\b(?:сантехническ|электромонтажн)\w*\s+работ/u',
            '/\b(?:фундамент|ленточн(?:ый|ого)|плитн(?:ый|ого)|свайн)/u',
            '/\b(?:ip|ип)\s*\+\s*частн(?:ая|ой)\s+практик/u',
            '/\b(?:сварк|отделк|отделочн|малярно[-\s]отделочн)/u',
            '/\b(?:комплексный\s+)?монтаж\s+(?:систем|инженер)/u',
            '/\b(?:профессиональн(?:ая|ой)\s+)?бригада\s+мастер/u',
            '/\b(?:ремонтно[-\s]строительн)/u',
            '/\b(?:демонтажник|грузчик|подсобн)/u',
            '/\bмонолит/u',
            '/\bгидроизол/u',
            '/\bкровельн/u',
            '/\bкровл[яиею]/u',
            '/\bметаллообработ/u',
            '/\bметаллоконструкц/u',
            '/\bобработк\w*\s+металл/u',
        ];

        foreach ($patterns as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    private function countProjectDesignSectionAbbreviations(string $lower): int
    {
        if (preg_match_all('/\b(?:раздел\s+)?(?:гп|ар|кр|кж|км|эс|сс|ов|тс|вк|нв|гсн|гсв|пpr|ппр)\b/u', $lower, $matches) !== false) {
            return count(array_unique($matches[0]));
        }

        return 0;
    }

    /**
     * Согласовано с промптами Pass 1/2: нет связного русскоязычного предложения услуг.
     */
    private function matchesSpamOrLowLexicalSignal(string $original): bool
    {
        $trimmed = trim($original);
        $len = mb_strlen($trimmed);
        if ($len < 16) {
            return false;
        }

        $withoutUrls = preg_replace('#https?://[^\s]+#iu', ' ', $trimmed);
        $withoutUrls = preg_replace('/\s+/u', ' ', (string) $withoutUrls);
        $withoutUrls = trim($withoutUrls);

        $cyr = $this->countCyrillicLetters($withoutUrls);
        $emojiSym = $this->countEmojiAndOrnamentalSymbols($withoutUrls);
        $latin = $this->countLatinLetters($withoutUrls);

        if ($len >= 22 && $cyr === 0) {
            return true;
        }

        if ($len >= 36 && $cyr < 10) {
            return true;
        }

        if ($len >= 28 && $emojiSym >= 14 && $cyr < 12) {
            return true;
        }

        if ($len >= 24 && $emojiSym >= 8 && $cyr < 6) {
            return true;
        }

        if ($len >= 45 && $latin >= 48 && $cyr < 5) {
            return true;
        }

        return false;
    }

    private function countCyrillicLetters(string $s): int
    {
        return preg_match_all('/\p{Cyrillic}/u', $s) ?: 0;
    }

    private function countLatinLetters(string $s): int
    {
        return preg_match_all('/\p{Latin}/u', $s) ?: 0;
    }

    private function countEmojiAndOrnamentalSymbols(string $s): int
    {
        return preg_match_all('/[\p{So}\p{Sk}]/u', $s) ?: 0;
    }

    private function matchesHiringOrStaffing(string $lower): bool
    {
        // Кадровый аутсорс («закрою вакансию», HR) часто написан как самопрезентация.
        // Маркер «меня зовут» не должен пропускать его в каталог строителей.
        if ($this->matchesRecruitmentAgencyOffer($lower)) {
            return true;
        }

        if ($this->looksLikePerformerOfferOrJobSeeker($lower)) {
            return false;
        }

        if ($this->matchesUnambiguousCustomerHiring($lower)) {
            return true;
        }

        if ($this->matchesTelegramJobLinkWithManualLaborSignals($lower)) {
            return true;
        }

        return $this->matchesContextualStaffingHeuristicSignals($lower);
    }

    /**
     * Агентство подбора персонала: закрытие вакансий, HR, рекрутинг.
     * Это не бригада и не поставка рабочих на объект.
     */
    private function matchesRecruitmentAgencyOffer(string $lower): bool
    {
        $explicit = [
            '/\bhr\b/u',
            '/эйч\s*-?\s*ар\b/u',
            '/кадров\w{0,6}\s+голод/u',
            '/кадров\w{0,3}\s+агентств/u',
            '/закро[юемт]\w{0,4}.{0,48}ваканси/u',
            '/ваканси\w{0,8}.{0,48}закры/u',
            '/закрыти[ея]\s+ваканси/u',
            '/\bрекрут/u',
            '/хедхант/u',
            '/head\s*hunter/u',
        ];

        if ($this->firstMatch($explicit, $lower, 'recruitment')) {
            return true;
        }

        // «Подбор персонала» в рекламе подрядчика («свои монтажники, подбор персонала на объект») — не HR-агентство.
        if (! ($this->mentionsFieldExecution($lower) && $this->hasPerformerOfferMarkers($lower))
            && $this->firstMatch(['/подбор\w{0,4}\s+(?:персонал|сотрудник)/u'], $lower, 'recruitment')) {
            return true;
        }

        if ($this->looksLikeFieldConstructionPerformer($lower)) {
            return false;
        }

        $genericOutsourcing = [
            '/(?:аутсорс|аутстафф|аутсорсинг)\w{0,8}.{0,48}(?:персонал|кадр|сотрудник|ваканси|кандидат)/u',
            '/(?:персонал|кадр|сотрудник|ваканси|кандидат).{0,48}(?:аутсорс|аутстафф|аутсорсинг)/u',
            '/за\s+(?:человека|кандидата)\b/u',
        ];

        if ($this->firstMatch($genericOutsourcing, $lower, 'outsourcing')) {
            return true;
        }

        return false;
    }

    /**
     * Явный найм со стороны заказчика: не отменяется маркерами «ищу работу» / «предлагаю услуги».
     */
    private function matchesUnambiguousCustomerHiring(string $lower): bool
    {
        $patterns = [
            '/\bтребуются\b/u',
            '/\bтребуется\s+помощник/u',
            '/(?<!\bкому\s)требуется\s+(мастер|бригада|человек|люди|рабоч|монтажник|сварщик|маляр|гипсокартонщик|строител|'.
                'плиточник|каменщик|подрядчик|кровель|фасадчик|электрик|сантехник|универсал|демонтаж|уборк|штукатур)/u',
            '/\bтребуется\s+подрядчик/u',
            '/(?<!\p{L})требуется.{0,120}строител/u',
            '/\bкто\s+занимается\b/u',
            '/\bкто\s+занимается\b.{0,260}\bбригада\s+из\s+\d{1,3}\s*человек\b/u',
            '/\bесть\s+.{0,24}объем.{0,220}\bбригада\s+из\s+\d{1,3}\s*человек\b/u',
            '/\bбригада\s+из\s+\d{1,3}\s*человек.{0,160}(?:жиль|жилье|суточн)/u',
            '/\bтолько\s+ип\s+и\s+ооо\b/u',
            '/\bаванс\s+\d{1,3}\s*%/u',
            '/\bчастных\s+лиц\b.{0,80}(?:не\s+беспокоить|просьба)/u',
            '/\bнужны\s+\d+\s*(человек|рабоч|мастер|специалист|cпециалист|бригада|маляр|гипсокартонщик)/u',
            '/\bнужны\s+(люди|рабоч)/u',
            '/\bнужен\s+(мастер|человек|рабоч|помощник|монтажник|сварщик)/u',
            // «Нужен 1 человек» — между «нужен» и «человек» часто стоит число; без этого паттерна найм не ловился
            '/\bнужен\s+\d{1,3}\s*человек/u',
            '/\bнужна\s+\d{1,3}\s*человек/u',
            '/\bнужно\s+\d{1,3}\s*[-–—]\s*\d{1,3}\s*человек/u',
            '/\bнужна\s+бригада/u',
            '/\bнужна\s+на\s+завтра\s+подработк/u',
            '/\bищем\s+(людей|мастер|бригад|рабоч|исполнител|подсоб)/u',
            '/\bищу\s+исполнител/u',
            '/\bесть\s+подработк/u',
            '/\bтребуются\b.{0,100}\b(моляр|гипсокартонщик|штукатур|покрас)/u',
            '/\b(моляр|гипсокартонщики|гипсокартонщик)\b.{0,120}\bтребуются\b/u',
        ];

        return $this->firstMatch($patterns, $lower, 'customer_hiring');
    }

    /**
     * Сигналы найма/смены, которые часто встречаются и у исполнителей («ищу подработку», «бригада 10–15 человек»).
     */
    private function matchesContextualStaffingHeuristicSignals(string $lower): bool
    {
        $patterns = [
            '/\bесть\s+работа/u',
            '/\bнужн[аоы]\s+подработк/u',
            '/\bоплат[ау]\s+за\s+смену/u',
            '/\bвыход\s+(сегодня|завтра)\b/u',
            '/\d+\s*[-–—]\s*\d+\s*человек/u',
            '/\bбригада\s+\d+\s*[-–—]\s*\d+/u',
            '/\bбригада\b.{0,80}\d+\s*[-–—]\s*\d+\s*человек/u',
            '/\bкто\s+свободен/u',
            '/\bесть\s+кто\s+(?:на\s+)?(?:объект|смену)/u',
            '/\bаванс\s+на\s+\d/u',
            '/\bинструмент\s+выда(?:ётся|ется|ют|ем|ёте|ете)\b/u',
            '/\bинструмент\s+предоставляется\b/u',
            '/\bпредоставляется\s+инструмент/u',
            '/\bвыда(?:ёт|ет|ём|ем)(?:ся)?\s+инструмент/u',
            '/\bесть\s+проживание\b/u',
            '/\bвыплат(?:ы|а)\s+два\s+раза\s+в\s+месяц/u',
            '/\bвыплат(?:ы|а)\s+каждый\s+этаж/u',
            '/\bоплат[ау]\s+из\s+расч[её]та\b/u',
            '/\bработ[аы]\s+по\s+\d+\s*час/u',
            '/\b\d+\s+раз[аы]?\s+в\s+неделю\b/u',
            '/\bещ[её]\s+одног[оа]\b/u',
            '/\bтрезвые\b/u',
            '/\bпатент\s*\(\s*если\s+не/u',
            '/\bоплат[ауио].{0,32}с\s+квадрат/u',
            '/\bтуры\s+есть\b/u',
            '/\bесть\s+\d+\s+колонн\b/u',
            // Оплата «день в день» за сделанный объём — типичный заказчик/субподряд, не прайс бригады «мы делаем»
            '/расчет\s+сразу.{0,25}день\s+в\s+день.{0,50}за\s+проделан/u',
        ];

        return $this->firstMatch($patterns, $lower, 'contextual_staffing');
    }

    /**
     * Исполнитель в каталоге: предлагает услуги, ищет заказ/работу, резюме, BIM/удалёнка.
     */
    private function looksLikePerformerOfferOrJobSeeker(string $lower): bool
    {
        if ($this->hasPerformerOfferMarkers($lower)) {
            return true;
        }

        if ($this->looksLikePerformerBrigadeSize($lower)) {
            return true;
        }

        $patterns = [
            '/\b(?:ищу|ишу|ищем)\s+(?:работу|подработку|шабашку|объем|объём|роботу|заказ|объект|заказчика)\b/u',
            // «ищем объемы», «ищу прямые заказы» (но не «ищу бригаду на объект»: между словами только прилагательное).
            '/\b(?:ищу|ишу|ищем)\s+(?:[а-яё]+(?:ые|ие|ое|ий|ых)\s+)?(?:объ[её]мы|заказы|объекты|подряды|заказчиков)\b/u',
            // Бригада/рабочие о себе: «освободилась бригада», «приехала бригада», «бригада маляров/универсалов».
            '/\b(?:освободил\w*|приехал\w*|свободн\w*|появил\w*)\s+(?:[а-яё]+\s+){0,2}бригад|бригад\w*\s+(?:освободил|приехал|появил)/u',
            '/\bбригад[аы]\s+(?:универсал\w*|[а-яё]{4,}ов|[а-яё]{4,}щиков)\b/u',
            '/\bрассмотр(?:ит|им|ю)\b.{0,30}\bобъ[её]м/u',
            '/\bесли\s+(?:у\s+вас\s+)?есть\s+объ[её]м/u',
            // Поставка рабочих: «предоставляем рабочих», «разнорабочие — на ваши объекты».
            '/\b(?:предоставля(?:ем|ю)|предостав(?:им|лю)|можем\s+предоставить)\s+(?:[а-яё]+\s+){0,3}(?:рабоч|разнорабоч|подсобник|бригад|людей|персонал)/u',
            '/\b(?:разнорабоч|подсобник|демонтажник|рабочи[ех])[а-яё]*\b.{0,40}\bна\s+(?:ваши\s+)?объект/u',
            '/\bв\s+поиске\s+(?:работы|подработки)\b/u',
            '/\b(?:предлага(?:ю|ем)|предоставля(?:ем|ю)|оказыва(?:ем|ю))\s+услуг/u',
            '/\b#?резюме\b/u',
            '/\bменя\s+зовут\b/u',
            '/\bзанимаюсь\b/u',
            '/\bнужна\s+работа\b/u',
            '/\bнужн[аоы]\s+подработк/u',
            '/\bнас\s+дво/u',
            '/\bне\s+даю\b.{0,48}\bподработк/u',
            '/\bкому\s+(?:требуется|нужен|нужна|нужны)\b/u',
            '/\b#(?:ищуработу|помогу|помощник|чертежник|услуга|revit|ревит|bim|фриланс|подработка|работа|удаленн)/ui',
            '/\b(?:revit|bim|autocad|визуализатор|чертежник|архитектор|сметчик).{0,120}\b(?:ищу|предлагаю|резюме|услуг|подработк|сроки)\b/ui',
            '/\b(?:revit|bim)\b/u',
            '/\b(?:сварщик|маляр|электрик|электромонтажник|отделочник|монтажник|штукатур|разнорабоч|сантехник|газорезчик|реставратор|грузчик).{0,96}\b(?:ищ(?:у|ем|ет)|готов(?:ы)?\s+выйти)\b/u',
            '/\bбригад[аы].{0,96}\b(?:предлага(?:ет|ем)|выполн(?:ит|им|ят)|ищем\s+работу|ищет\s+работу|ищет\s+объем|ищет\s+объём|возьм(?:ет|ем|ём)|ищем\s+заказчика|ищем\s+объект)\b/u',
            '/\b(?:готов(?:ы)?\s+(?:выйти|выскочим)|выходим|выйдем)\s+(?:на\s+)?(?:любую\s+)?(?:подработк|работ)/u',
            '/\bработаем\s+сами\b/u',
            '/\bуважаемые\s+заказчик/u',
            '/\b(?:если\s+у\s+вас\s+есть\s+работа|нужны\s+рабочие\s+руки|если\s+вам\s+нужны\s+люди)\b/u',
            '/\bработаем\b.{0,80}\bу\s+кого\s+есть\s+работа\b/u',
            '/\bу\s+кого\s+есть\s+работа\b/u',
            '/\bесть\s+разнорабоч/u',
            '/\b(?:механизированн|механезированн)[а-яё]*\s+штукатур/u',
            '/\b(?:срочно\s+)?нужен\s+человек\s+на\s+объект\b/u',
            '/\bчасто\s+обращаются\s+с\s+запросом\b/u',
        ];

        foreach ($patterns as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * «Бригада 10–15 человек» у исполнителя; у заказчика в том же тексте обычно есть «требу»/«нужн».
     */
    private function looksLikePerformerBrigadeSize(string $lower): bool
    {
        if (preg_match('/\bбригад[аы].{0,96}\d+\s*[-–—]\s*\d+\s*человек/u', $lower) !== 1) {
            return false;
        }

        return preg_match('/\b(?:требу|нужн|ищем\s+людей)/u', $lower) !== 1;
    }

    /**
     * Рекрутинговые каналы / «объявления о работе»: t.me/... вместе с явными признаками найма полевых бригад.
     */
    private function matchesTelegramJobLinkWithManualLaborSignals(string $lower): bool
    {
        if (preg_match('/(?:^|[\s,.;:!?])(?:https?:\/\/)?(?:t|т)\.me\//iu', $lower) !== 1) {
            return false;
        }

        return (bool) preg_match(
            '/\d+\s*человек|ещ[её]\s+одног|писать\s+в\s+лс|пишите\s+в\s+лс|трезвые|'.
                'перфоратор|сбивать\s+штукатур|на\s+этаж|руб\.?\s*\/\s*квадра|\bр\.\s*с\s+квадра/u',
            $lower
        );
    }

    /**
     * Подработка/разовый заказ: одновременно есть и размер/условия оплаты (в т.ч. аванс, «по факту»),
     * и числовой объём работ, и геолокация/адрес или конкретные дата/время выхода.
     */
    private function matchesGigSpecificationBundle(string $lower): bool
    {
        // Прайс/м² с явной самопрезентацией («выполним», «предлагаем услуги») — не гиг-заказ.
        if ($this->hasSelfOfferEvidence($lower)) {
            return false;
        }

        if (! $this->hasGigPaymentTerms($lower)) {
            return false;
        }

        if (! $this->hasConcreteWorkVolume($lower)) {
            return false;
        }

        if (! $this->hasPlaceOrTimeConstraint($lower)) {
            return false;
        }

        return true;
    }

    private function hasGigPaymentTerms(string $t): bool
    {
        if (preg_match('/оплат[аио]\s+по\s+факту|по\s+факту\s+(?:выполн|сделан|сделанн)/u', $t) === 1) {
            return true;
        }

        if (preg_match('/\bаванс\b/u', $t) === 1) {
            return true;
        }

        if (preg_match(
            '/\d+(?:[\s,.]\d+)?\s*(?:тыс\.?|тысячи?)?\s*(?:₽|руб|руб\.|р\.)\b'.
            '|\d+\s*[₽руб]\b|\d+\s*руб\.?\s*\/\s*(?:м|м\s*[²2]|час|ч\.)\b'.
            '|\d+\s*р\.?\s*\/\s*(?:м|ч)/u',
            $t
        ) === 1) {
            return true;
        }

        if (preg_match('/\bцена\s*[:.]?\s*\d/u', $t) === 1) {
            return true;
        }

        if (preg_match('/\bцена\s+от\s+вас\b/u', $t) === 1) {
            return true;
        }

        if (preg_match('/\bстоимость\s*:/u', $t) === 1) {
            return true;
        }

        if (preg_match('/\bоплат[аио].{0,40}\d.{0,6}(?:руб|₽|р\.|тыс)/u', $t) === 1) {
            return true;
        }

        return false;
    }

    private function hasConcreteWorkVolume(string $t): bool
    {
        if (preg_match(
            '/\d+(?:[\s,.]\d+)?\s*(?:м²|м2|м\s*²|м\s*2|кв\.?\s*м|м\.?\s*кв|[mм]2)\b/iu',
            $t
        ) === 1) {
            return true;
        }

        // «по 9-10 квадратов», «40 квадратов каждая» — объём без м² в явном виде
        if (preg_match('/\d+\s*[-–]\s*\d+\s+квадрат/u', $t) === 1) {
            return true;
        }

        if (preg_match('/\b\d+\s+квадрат(?:ов|а|ы)\b/u', $t) === 1) {
            return true;
        }

        // Типичный заказ отделки: N колонн (леса/архитектурные тела под штукатурку)
        if (preg_match('/\b\d+\s+колонн\b/u', $t) === 1 || preg_match('/\bесть\s+\d+\s+колонн\b/u', $t) === 1) {
            return true;
        }

        if (preg_match('/\bвысот[аеы]\s+\d+\s*метр/u', $t) === 1) {
            return true;
        }

        if (preg_match('/\bоб[ъь][её]м[аея]?\s*[:.]?\s*\d+/u', $t) === 1) {
            return true;
        }

        if (preg_match('/начальн.{0,16}об[ъь][её]м.{0,20}\d+/u', $t) === 1) {
            return true;
        }

        return false;
    }

    private function hasPlaceOrTimeConstraint(string $lower): bool
    {
        if ($this->matchesCommaSeparatedLocationLine($lower)) {
            return true;
        }

        if (preg_match(
            '/\b(?:ул\.|улиц|наб\.|набережн|просп\.|проспект|переул|пр\.|шоссе|ш\.)\s/u',
            $lower
        ) === 1) {
            return true;
        }

        if (preg_match('/\bд\.?\s*\d+/u', $lower) === 1 || preg_match('/\bдом\s+\d+/u', $lower) === 1) {
            return true;
        }

        if (preg_match('/\b(?:метро|[мm]\.)\s*[а-яёa-z0-9«»\-]{1,40}/ui', $lower) === 1) {
            return true;
        }

        if (preg_match('/\bкаменн[а-яё]*\s+остров[а-яё]*\b/u', $lower) === 1) {
            return true;
        }

        if (preg_match('/\bг\.?\s+[а-яё\-]{2,30}\b/u', $lower) === 1) {
            return true;
        }

        if (preg_match(
            '/\b[а-яё]{4,22}\s+[-–]\s+[а-яё]{4,22}\b/u',
            $lower
        ) === 1) {
            return true;
        }

        if (preg_match(
            '#\d{1,2}[./]\d{1,2}[./]\d{2,4}|\d{1,2}\s+(?:январ|феврал|марта|апрел|ма[йя]|июн|июл|август|сентябр|октябр|ноябр|декабр)#u',
            $lower
        ) === 1) {
            return true;
        }

        if (preg_match(
            '/\b(?:завтра|послезавтра|с\s+завтрашн|на\s+завтра|сегодня\s+к|к\s+\d{1,2}[:.]\d{0,2}|смена\s+к)\b/u',
            $lower
        ) === 1) {
            return true;
        }

        if (preg_match('/\b(?:выходить|выйти)\s+нужно.{0,32}завтра/u', $lower) === 1) {
            return true;
        }

        if ($this->matchesSingleWordNonJobLocationLine($lower)) {
            return true;
        }

        return false;
    }

    /**
     * Шапка «Санкт-Петербург, Сестрорецк» в начале (одна строка или с продолжением текста через пробел).
     */
    private function matchesCommaSeparatedLocationLine(string $lower): bool
    {
        $m = [];
        if (preg_match('/^([\p{Cyrillic}\s\-]{5,52}),\s*([\p{Cyrillic}\-]{4,38})\s+/u', $lower, $m) !== 1) {
            if (preg_match('/^([\p{Cyrillic}\s\-]{5,52}),\s*([\p{Cyrillic}\-]{4,38})$/u', $lower, $m) !== 1) {
                $m = [];
                foreach (preg_split("/\r\n|\n|\r/", $lower) as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    if (preg_match('/^([\p{Cyrillic}\s\-]{5,52}),\s*([\p{Cyrillic}\-]{4,38})$/u', $line, $m) === 1) {
                        break;
                    }
                }
            }
        }

        if ($m === []) {
            return false;
        }

        $a = trim($m[1]);
        $b = trim($m[2]);

        if (preg_match('/\d/u', $a) || preg_match('/\d/u', $b)) {
            return false;
        }

        if (preg_match(
            '/делаем|выполня|оказыва|ищем\s+заказ|ищу\s+заказ|бригада|звоните|пишите|мастер/u',
            $a
        )) {
            return false;
        }

        if (preg_match(
            '/цена|руб|₽|р\\/|м²|м2|кв\\.?\\s*м|работ|шпакл|покрас|звон|пишит|телефон|оплат|слои?|слоя/u',
            $a
        )) {
            return false;
        }

        $bNorm = mb_strtolower($b);
        if (in_array($bNorm, ['привет', 'коллеги', 'друзья', 'всем', 'добрый', 'день', 'цена', 'оплата'], true)) {
            return false;
        }

        if (! preg_match('/^[\p{Cyrillic}\s\-]+$/u', $a) || ! preg_match('/^[\p{Cyrillic}\-]+$/u', $b)) {
            return false;
        }

        return str_contains($a, '-') || str_contains($a, ' ') || mb_strlen($a) >= 5;
    }

    /**
     * Одно слово в строке похоже на топоним (г. без «г.»), не заголовок работ.
     */
    private function matchesSingleWordNonJobLocationLine(string $lower): bool
    {
        foreach (preg_split("/\r\n|\n|\r/", $lower) as $line) {
            $line = trim($line);
            if (mb_strlen($line) < 5 || mb_strlen($line) > 42) {
                continue;
            }
            if (str_contains($line, ' ')) {
                continue;
            }
            if (! preg_match('/^[а-яёіґ\-]+$/u', $line)) {
                continue;
            }
            if (preg_match(
                '/работ|штукатур|маляр|потол|покрас|срочно|требу|нужн|заделка|слой|шпакл|грунт|шлифов|'.
                'покраск|аквапанель|сапфир|стеклохолст|шпаклев|безвоздушн|укладк|демонтаж|монтаж|электрик/u',
                $line
            )) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Короткое сообщение-заказ («нужно смонтировать…», «нужно произвести укладку…») без маркеров исполнителя.
     */
    private function matchesShortCustomerRequestWithoutPerformer(string $original, string $lower): bool
    {
        if (mb_strlen($original) > 420) {
            return false;
        }

        if ($this->hasPerformerOfferMarkers($lower)) {
            return false;
        }

        $order = '/(?:^|[\s,.;:!?—\-])(?:нужно|надо|срочно\s+нужно)\s+(?:под\s+)?(?:смонтировать|установить|сделать|снять|демонтировать|провести|починить|построить|заменить|произвести|выполнить|исправить|подготовить)\b/u';
        if (preg_match($order, $lower) === 1) {
            return true;
        }

        return preg_match(
            '/\b(?:нужно|надо|срочно\s+нужно).{0,56}(?:исправить|смонтировать|установить|сделать|выполнить|произвести)\b/u',
            $lower
        ) === 1;
    }

    /**
     * Разовая подработка от заказчика: задача инфинитивом + ОДНА фиксированная сумма, без самопрезентации.
     * «Ковер постелить и подогнать 3500», «Собрать и установить 5 800 ₽», «8000 за то, чтобы переставить тумбы».
     * Прайс (несколько сумм, ₽/м², «от N») и объявления исполнителя сюда не попадают.
     */
    private function matchesSingleFeeGigOrder(string $original, string $lower): bool
    {
        if (mb_strlen($original) > 600 || $this->hasSelfOfferEvidence($lower)) {
            return false;
        }

        // Единица измерения или «от N» — это прайс исполнителя.
        if (preg_match('/(?:₽|руб\w*|\dр)\.?\s*(?:\/|за\s)\s*(?:м|кв|шт|час|ч\b|точк|пог)|\bот\s+\d{3,}|\bза\s+(?:м\b|м[²2]|кв|шт|точк|пог)/u', $lower) === 1) {
            return false;
        }

        $money = '(?<![\d.,])\d{1,3}(?:[ .]\d{3})+(?:\s*(?:₽|руб\w*|р\b|тыс\w*))?|(?<![\d.,])\d{3,6}\s*(?:₽|руб\w*|р\b|тыс\w*)';
        $bare = '(?:^|\n)\s*\d{4,5}\s+за\b|\b\d{4,5}\s*$';
        $amounts = preg_match_all('/'.$money.'/u', $lower);
        $hasFee = $amounts === 1 || ($amounts === 0 && preg_match('/'.$bare.'/u', trim($lower)) === 1);
        if (! $hasFee) {
            return false;
        }

        // Задача инфинитивом («постелить», «собрать», «переставить») или оборот заказчика.
        $task = '/\b[а-я]{4,}(?:ить|ать|ять|еть|оть|уть)(?:ся)?\b|расчита[её]мся|рассчита[её]мся|уже\s+купили|покажем/u';

        return preg_match($task, $lower) === 1;
    }

    /**
     * Строка заказа без «мы делаем»: «Укладка газоблока … 600 м² … 650 ₽/м²».
     */
    private function matchesCompactUnitPriceWorkOrder(string $original, string $lower): bool
    {
        if (mb_strlen($original) > 220) {
            return false;
        }

        if ($this->hasPerformerOfferMarkers($lower) || $this->looksLikePerformerOfferOrJobSeeker($lower)) {
            return false;
        }

        return preg_match(
            '/\b(?:укладк|монтаж|демонтаж|штукатур|покрас|кладк|отделк|шпаклев|шпатлев|гипсокартон|газоблок|пеноблок|плитк)'.
            '.{0,96}\d+(?:[\s,.]\d+)?\s*(?:м²|м2|м\s*2|кв\.?\s*м)'.
            '.{0,72}(?:₽|руб\.?|\d+\s*р\.?)'.
            '.{0,24}(?:за\s*)?(?:м²|м2|м\s*2|кв\.?\s*м)\b/us',
            $lower
        ) === 1;
    }

    private function hasPerformerOfferMarkers(string $lower): bool
    {
        $markers = [
            '/\bвыполня(?:ю|им|ем|ят)\b/u',
            '/\bвыполн(?:им|ит|ят|ю)\b/u',
            '/\bдела(?:ю|ем)\b/u',
            '/\bнаш[аи]?\s+(?:бригада|услуг|компания)/u',
            // «Предлагаю 6500 руб + обед» — заказчик называет оплату, а не услугу.
            '/\bпредлага(?:ю|ем)\b(?!\s*(?:\d|оплат|цен))/u',
            '/\bзанима(?:ю|ем)ся\b/u',
            '/\b(?:приезжаю|приеду|выезжаю|решаю|помогу|помогаем|работаю|работаем)\b/u',
            '/\bгаранти[яюией]\b/u',
            '/\bвыполнени[ея]\s+(?:\S+\s+){0,2}работ/u',
            '/\b(?:изготов(?:им|ляем|ляю|авливаем|авливаю)|монтиру(?:ем|ю)|устраива(?:ем|ю)|возводим|строим|производим|осуществля(?:ем|ю))\b/u',
            '/\bсвободн\w+\s+бригад/u',
            '/\bуслуги\s*:/u',
            '/\bоказыва(?:ю|ем)\b/u',
            '/\bмы\s+бригада/u',
            '/\bя\s+мастер/u',
            '/\bя\s+электрик/u',
            '/\bя\s+сантехник/u',
            '/\bищем\s+заказ/u',
            '/\bищу\s+заказ/u',
            '/\bищу\s+объект/u',
            '/\bвозьму\s+объ/u',
            '/\bвозьмём\b/u',
            '/\bвозьмем\b/u',
            '/\bвозьмём\s+объ/u',
            '/\bработаем\s+по/u',
            '/\bвыезжаем\b/u',
            '/\bсвободн[ая]\s+бригада/u',
            '/\bсвободен.{0,40}(?:объ|заказ|выезд)/u',
        ];

        foreach ($markers as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return $this->looksLikeContractorSelfIntro($lower);
    }

    /**
     * Бригада/организация о себе: «Мы — подрядная организация», «Бригада каменщиков возьмут объём»,
     * «Берём на подряд», «Готова взять», «Сдадим в аренду». Не действует, если в тексте явный найм.
     */
    private function looksLikeContractorSelfIntro(string $lower): bool
    {
        if (preg_match('/требу(?:ется|ются|ем)\b|вакансия|\bз\/п\b|ищем\s+(?:людей|мастер\w*|рабочих|работников|сотрудник\w*|бригад\w*)|нуж(?:ен|н[аыо]?)\s+(?:мастер|бригад|рабоч|люди|монтажник|маляр|плиточник|отделочник)/u', $lower) === 1) {
            return false;
        }

        $intro = [
            '/\bмы\s*[—–-]\s*[а-яё]/u',
            '/\bмы\s+здесь\b|\b(?:предоставля|оказыва|выполня|предлага)ет\b/u',
            '/\bмы\s+(?:профессионал|команда|бригада|специалист|организаци|компани|фирма|подрядн|можем|сможем|сделаем)/u',
            '/\b(?:сделаем|сможем|могу\s+предложить|можем\s+предложить|хочу\s+предложить)\b/u',
            '/\bготов[аыо]?\s+(?:взять|выполн|работать|приступить|к\s+работе)/u',
            '/\b(?:берем|берём)\s+(?:на|в|объ|заказ|ремонт)/u',
            '/\bвозьм(?:у|ем|ут|ет)\b/u',
            '/\b(?:прим[еу]м?|принимаем)\s+в\s+работу/u',
            '/\bорганизаци\w*\s+с\s+опытом/u',
            '/\bесть\s+бригада\b|\b(?:слаженн|опытн)\w*\s+бригада|\bсо\s+своей\s+(?:бригад|команд)/u',
            '/\bбригада\s+(?:профессионал|квалифицирован|строител|универсал|славян|рф)/u',
            '/\bкоманда\s+(?:опытн|профессионал|специалист|возьм)/u',
            '/\bя\s+(?:частн|ип\b|самозанят|мастер|универсал|прораб)/u',
            '/\bпрораб\s+со\s+своей/u',
            '/\bустанавлива(?:ю|ем)\b|\bпрофессионально\s+\w+/u',
            '/\b(?:ищут|ищет)\s+(?:\S+\s+){0,2}(?:объ[её]м|заказ|объект)/u',
            '/\b(?:сдадим|сдаю|сдаем|сдаём)\s+в\s+аренду|\bаренд[аы]\s+(?:экскаватор|спецтехник|техник|автокран|оборудован|инструмент)|\bдоступен\s+к\s+работе/u',
        ];

        foreach ($intro as $re) {
            if (preg_match($re, $lower) === 1) {
                return true;
            }
        }

        return false;
    }
}
