<?php
/**
 * PRO upsell content, generated from the plogins.com registry by
 * scripts/gen-pro-upsell.mjs. The admin upsell renders this; curate the
 * feature list to fit this plugin's settings screen (do not invent features).
 *
 * @package plogins-waitlist-pro
 */

defined('ABSPATH') || exit;

return [
    'name'       => 'Waitlist PRO',
    'url'        => 'https://plogins.com/plogins-waitlist-pro/pricing/',
    'campaign'   => 'plogins-waitlist',
    'locales'    => ['pl', 'de', 'es'],
    'sellable'   => true,
    'price_from' => 29,
    'currency'   => 'EUR',
    'lead'       => [
        'en' => 'Demand analytics, double opt-in, scheduled sends, category segmentation and advanced CSV export ship in the current PRO release.',
        'pl' => 'Analityka popytu, double opt-in, harmonogramy wysyłki, segmentacja kategorii i zaawansowany eksport CSV są dostępne w bieżącym wydaniu PRO.',
    ],
    'features'   => [
        [
            'en' => ['title' => 'Demand analytics', 'desc' => 'WooCommerce > Waitlist: Analytics, pending signups per product, top out-of-stock demand, demand and subscriber CSV exports.'],
            'pl' => ['title' => 'Analityka popytu', 'desc' => 'Ekran WooCommerce > Waitlist: Analytics, oczekujące zapisy dla każdego produktu, najbardziej poszukiwane produkty, których brak w magazynie, eksport CSV popytu i subskrybentów.'],
        ],
        [
            'en' => ['title' => 'Double opt-in', 'desc' => 'WooCommerce > Waitlist: Double Opt-In, optional email confirmation before signup. Links expire after seven days.'],
            'pl' => ['title' => 'Double opt-in', 'desc' => 'WooCommerce > Waitlist: Double Opt-In, opcjonalne potwierdzenie e-mail przed zapisem. Link ważny siedem dni.'],
        ],
        [
            'en' => ['title' => 'Scheduled sends', 'desc' => 'WooCommerce > Waitlist: Scheduled Sends, stagger notifications with configurable batch size and interval.'],
            'pl' => ['title' => 'Harmonogramy wysyłki', 'desc' => 'WooCommerce > Waitlist: Scheduled Sends, powiadomienia w partiach z konfigurowalnym rozmiarem i odstępem czasu.'],
        ],
        [
            'en' => ['title' => 'Category segmentation', 'desc' => 'WooCommerce > Waitlist: Segmentation, notify only for selected product categories (include or exclude).'],
            'pl' => ['title' => 'Segmentacja kategorii', 'desc' => 'WooCommerce > Waitlist: Segmentation, powiadomienia tylko dla wybranych kategorii (uwzględnij lub wyklucz).'],
        ],
        [
            'en' => ['title' => 'Advanced CSV export', 'desc' => 'Demand CSV with SKU, stock status, categories and URLs; subscriber CSV with product metadata.'],
            'pl' => ['title' => 'Zaawansowany eksport CSV', 'desc' => 'Eksport popytu ze SKU, stanem i kategoriami oraz eksport oczekujących subskrybentów z metadanymi produktu.'],
        ],
    ],
];
