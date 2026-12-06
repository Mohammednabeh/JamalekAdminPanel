<?php
/**
 * Currencies — the 25-currency list every new center picks from.
 *
 * Copied verbatim from the legacy panel's organization settings
 * (client/src/settings-ui.tsx, CURRENCIES — 25 entries). The list is DATA,
 * not code: S1 may move it to the database, but the set of 25 stays the same
 * unless the owner approves a change.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Core;

final class Currencies
{
    /** @var list<array{code: string, name: string, symbol_ar: string, symbol_en: string}> */
    public const ALL = [
        ['code' => 'EGP', 'name' => 'الجنيه المصري', 'symbol_ar' => 'ج.م', 'symbol_en' => 'EGP'],
        ['code' => 'SAR', 'name' => 'الريال السعودي', 'symbol_ar' => 'ر.س', 'symbol_en' => 'SAR'],
        ['code' => 'AED', 'name' => 'الدرهم الإماراتي', 'symbol_ar' => 'د.إ', 'symbol_en' => 'AED'],
        ['code' => 'KWD', 'name' => 'الدينار الكويتي', 'symbol_ar' => 'د.ك', 'symbol_en' => 'KWD'],
        ['code' => 'QAR', 'name' => 'الريال القطري', 'symbol_ar' => 'ر.ق', 'symbol_en' => 'QAR'],
        ['code' => 'BHD', 'name' => 'الدينار البحريني', 'symbol_ar' => 'د.ب', 'symbol_en' => 'BHD'],
        ['code' => 'OMR', 'name' => 'الريال العماني', 'symbol_ar' => 'ر.ع', 'symbol_en' => 'OMR'],
        ['code' => 'JOD', 'name' => 'الدينار الأردني', 'symbol_ar' => 'د.أ', 'symbol_en' => 'JOD'],
        ['code' => 'MAD', 'name' => 'الدرهم المغربي', 'symbol_ar' => 'د.م', 'symbol_en' => 'MAD'],
        ['code' => 'TND', 'name' => 'الدينار التونسي', 'symbol_ar' => 'د.ت', 'symbol_en' => 'TND'],
        ['code' => 'DZD', 'name' => 'الدينار الجزائري', 'symbol_ar' => 'د.ج', 'symbol_en' => 'DZD'],
        ['code' => 'LBP', 'name' => 'الليرة اللبنانية', 'symbol_ar' => 'ل.ل', 'symbol_en' => 'LBP'],
        ['code' => 'IQD', 'name' => 'الدينار العراقي', 'symbol_ar' => 'د.ع', 'symbol_en' => 'IQD'],
        ['code' => 'SDG', 'name' => 'الجنيه السوداني', 'symbol_ar' => 'ج.س', 'symbol_en' => 'SDG'],
        ['code' => 'USD', 'name' => 'الدولار الأمريكي', 'symbol_ar' => '$', 'symbol_en' => '$'],
        ['code' => 'EUR', 'name' => 'اليورو', 'symbol_ar' => '€', 'symbol_en' => '€'],
        ['code' => 'GBP', 'name' => 'الجنيه الإسترليني', 'symbol_ar' => '£', 'symbol_en' => '£'],
        ['code' => 'TRY', 'name' => 'الليرة التركية', 'symbol_ar' => '₺', 'symbol_en' => '₺'],
        ['code' => 'CNY', 'name' => 'اليوان الصيني', 'symbol_ar' => '¥', 'symbol_en' => '¥'],
        ['code' => 'JPY', 'name' => 'الين الياباني', 'symbol_ar' => '¥', 'symbol_en' => '¥'],
        ['code' => 'INR', 'name' => 'الروبية الهندية', 'symbol_ar' => '₹', 'symbol_en' => '₹'],
        ['code' => 'PKR', 'name' => 'الروبية الباكستانية', 'symbol_ar' => '₨', 'symbol_en' => '₨'],
        ['code' => 'CHF', 'name' => 'الفرنك السويسري', 'symbol_ar' => 'CHF', 'symbol_en' => 'CHF'],
        ['code' => 'CAD', 'name' => 'الدولار الكندي', 'symbol_ar' => '$', 'symbol_en' => '$'],
        ['code' => 'AUD', 'name' => 'الدولار الأسترالي', 'symbol_ar' => '$', 'symbol_en' => '$'],
    ];

    /** @return array{code: string, name: string, symbol_ar: string, symbol_en: string}|null */
    public static function find(string $code): ?array
    {
        foreach (self::ALL as $currency) {
            if ($currency['code'] === strtoupper($code)) {
                return $currency;
            }
        }
        return null;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_column(self::ALL, 'code');
    }
}
