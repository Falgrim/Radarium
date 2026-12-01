<?php

declare(strict_types=1);

require __DIR__.'/vendor/autoload.php';

use App\Services\CatalogPublicationBuilderNonServiceSignals;

$s = new CatalogPublicationBuilderNonServiceSignals;
$t = '#чертежник #помогу Добрый день! меня зовут Дина Лазарева, закончила МГСУ по направлению';

echo 'reasons: ';
var_export($s->reasons($t));
echo "\n";

$ref = new ReflectionClass($s);
foreach (['matchesNonFieldConstructionService', 'matchesRevitBimOfficeDrafting', 'looksLikeFieldConstructionPerformer', 'matchesExplicitOfficeOrDigitalService'] as $m) {
    $method = $ref->getMethod($m);
    $method->setAccessible(true);
    $norm = $ref->getMethod('normalizeForMatch');
    $norm->setAccessible(true);
    $lower = $norm->invoke($s, mb_strtolower(trim($t)));
    $args = $m === 'matchesNonFieldConstructionService' ? [$t, $lower] : [$lower];
    echo $m.': '.var_export($method->invoke($s, ...$args), true)."\n";
}

echo 'hashtag re: '.var_export((bool) preg_match('/\b#(?:чертежник|revit|ревит|bim|дизайн)\b/u', mb_strtolower($t)), true)."\n";
echo 'pomogu re: '.var_export((bool) preg_match('/\b(?:#услуга|#помогу|предлага(?:ю|ем)|предоставля(?:ю|ем)|разрабатыва(?:ю|ем))\b/u', mb_strtolower($t)), true)."\n";
