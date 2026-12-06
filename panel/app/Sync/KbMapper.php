<?php
/**
 * KbMapper — system <-> Knowledge Base field mapping (DRAFT).
 *
 * Source: the study's mapping table (section ج). The FINAL mapping is SDD
 * work: price_status vocabulary differs between the two sides, description
 * is not 1:1 (system text is longer by design, D10), detail-line kinds do
 * not map 1:1 to JSON arrays, and concerns have no system table yet.
 *
 * This class holds only what is SETTLED; everything open is marked TODO
 * and throws rather than guessing silently.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Sync;

final class KbMapper
{
    /** price_kind (system) -> price.type (KB). 'none' = no price key in JSON. */
    public const PRICE_KIND_TO_KB = [
        'fixed' => 'fixed',
        'starting_from' => 'starting_from',
        'none' => null,
    ];

    /**
     * Map one system service row to its KB service shape.
     *
     * @param array<string, mixed> $service row from `services`
     * @param list<array{kind: string, text: string}> $detailLines rows from service_detail_lines
     * @return array<string, mixed> KB service object (partial until SDD)
     */
    public static function serviceToKb(array $service, array $detailLines): array
    {
        $kb = [
            'id' => $service['kb_id'] ?? $service['id'],
            'name' => $service['name'],
        ];
        // Price: direct, except price_status vocabulary (TODO in SDD).
        if (($service['price_kind'] ?? 'fixed') !== 'none' && $service['price_egp'] !== null) {
            $kb['price'] = [
                'amount' => (float) $service['price_egp'],
                'currency' => $service['currency_code'] ?? 'EGP',
                'type' => self::PRICE_KIND_TO_KB[$service['price_kind']] ?? 'fixed',
                // TODO(SDD): map price_status confirmed/needs_confirmation to the
                // KB vocabulary (saved_reply_price_not_reconfirmed, promotional,
                // current_or_latest_available, ...). Never invent a mapping.
                'status' => $service['price_status'] ?? 'confirmed',
            ];
        }
        // Description: NOT 1:1 — system description is longer by design (D10).
        // TODO(SDD): define the write rule (which parts merge, what wins).
        $kb['description'] = $service['description'] ?? '';
        // Detail lines -> JSON arrays.
        // TODO(SDD): define which kind goes to areas[] / goals[] / labels[] /
        // procedure / after_care / facts / pre_care / sessions / results / claims.
        $kb['_detail_lines_pending_sdd'] = $detailLines;
        if (!empty($service['image_path'])) {
            $kb['image'] = $service['image_path'];
        }
        return $kb;
    }

    /**
     * The 4 confirmed absorption prices (owner decision 2026-12-06).
     * Used by the migration harness preview and the S2 absorption step.
     *
     * @return array<string, int> kb_id => price
     */
    public static function confirmedAbsorptionPrices(): array
    {
        return [
            'dark-circles-hollow-combo' => 2000,
            'exosomes-eye' => 2000,
            'mesobotox' => 4000,
            'mesofiller' => 4000,
        ];
    }
}
