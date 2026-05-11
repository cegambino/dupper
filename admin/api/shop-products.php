<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

/** Deutsche Preisangabe → float (z. B. 2.073,50 €) */
function shop_parse_price_eur(string $line): ?float
{
    if (!preg_match('/Preis:\s*([\d\.\s]*\d),\s*(\d{2})\s*€/iu', $line, $m)) {
        return null;
    }
    $int = str_replace(['.', ' ', "\xc2\xa0"], '', $m[1]);
    $dec = $m[2];
    if (!is_numeric($int)) {
        return null;
    }
    $n = (float) ($int . '.' . $dec);

    return round($n, 2);
}

/**
 * Liest Infos.txt aus portal/shop/Produkte/{Kategorie}/{Ordner}/Infos.txt
 *
 * @return array{title: string, description: string, features: list<string>, specs: array<string, string>, price: ?float}
 */
function shop_parse_infos_txt(string $raw): array
{
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $lines = preg_split('/\R/u', $raw) ?: [];
    $title = '';
    $descriptionLines = [];
    $featureLines = [];
    $specs = [];
    $price = null;
    $phase = 'seek'; // seek | title | desc | feat

    foreach ($lines as $line) {
        $t = rtrim($line, "\r\n");
        $trim = trim($t);

        if ($phase === 'seek' && str_starts_with($trim, 'Titel:')) {
            $title = trim(substr($trim, strlen('Titel:')));
            continue;
        }
        if ($trim === 'Beschreibung:') {
            $phase = 'desc';
            continue;
        }
        if ($trim === 'Funktionen:') {
            $phase = 'feat';
            continue;
        }
        if (stripos($trim, 'Preis:') === 0) {
            $price = shop_parse_price_eur($trim);
            break;
        }

        if ($phase === 'desc') {
            if ($trim === '') {
                continue;
            }
            if (preg_match('/^([^:]+):\s*(.+)$/u', $trim, $mm) && strlen($mm[1]) < 48) {
                $specs[trim($mm[1])] = trim($mm[2]);
            }
            $descriptionLines[] = $trim;
        } elseif ($phase === 'feat') {
            if (preg_match('/^\s*-\s*(.+)$/u', $t, $fm)) {
                $featureLines[] = trim($fm[1]);
            }
        }
    }

    $description = trim(implode("\n", $descriptionLines));

    return [
        'title' => $title,
        'description' => $description,
        'features' => $featureLines,
        'specs' => $specs,
        'price' => $price,
    ];
}

/** Erlaubte Bilddateien im Produktordner (relativ zu /shop/) */
function shop_collect_images(string $productDirFs, string $webBase): array
{
    $ext = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
    $out = [];
    if (!is_dir($productDirFs)) {
        return $out;
    }
    $files = scandir($productDirFs) ?: [];
    $candidates = [];
    foreach ($files as $f) {
        if ($f === '.' || $f === '..' || $f === 'Infos.txt') {
            continue;
        }
        $pathFs = $productDirFs . DIRECTORY_SEPARATOR . $f;
        if (!is_file($pathFs)) {
            continue;
        }
        $lower = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (!in_array($lower, $ext, true)) {
            continue;
        }
        $candidates[$f] = filemtime($pathFs) ?: 0;
    }
    if ($candidates === []) {
        return $out;
    }
    uksort($candidates, static function (string $a, string $b): int {
        return strnatcasecmp($a, $b);
    });
    foreach (array_keys($candidates) as $f) {
        $out[] = [
            'src' => $webBase . '/' . rawurlencode($f),
            'alt' => pathinfo($f, PATHINFO_FILENAME),
        ];
    }

    return $out;
}

function shop_scan_produkte(): array
{
    $baseFs = APP_PATH . DIRECTORY_SEPARATOR . 'shop' . DIRECTORY_SEPARATOR . 'Produkte';
    if (!is_dir($baseFs)) {
        return [];
    }
    $products = [];
    $categories = scandir($baseFs) ?: [];
    foreach ($categories as $cat) {
        if ($cat === '.' || $cat === '..') {
            continue;
        }
        $catFs = $baseFs . DIRECTORY_SEPARATOR . $cat;
        if (!is_dir($catFs)) {
            continue;
        }
        $slugs = scandir($catFs) ?: [];
        foreach ($slugs as $slug) {
            if ($slug === '.' || $slug === '..') {
                continue;
            }
            $productFs = $catFs . DIRECTORY_SEPARATOR . $slug;
            if (!is_dir($productFs)) {
                continue;
            }
            $infosFs = $productFs . DIRECTORY_SEPARATOR . 'Infos.txt';
            if (!is_readable($infosFs)) {
                continue;
            }
            $raw = (string) file_get_contents($infosFs);
            $parsed = shop_parse_infos_txt($raw);
            if ($parsed['title'] === '' || $parsed['price'] === null || $parsed['price'] <= 0) {
                continue;
            }
            $id = $cat . '/' . $slug;
            $encSeg = static function (string $s): string {
                return implode('/', array_map(static function (string $x): string {
                    return rawurlencode($x);
                }, explode('/', str_replace('\\', '/', $s))));
            };
            $webBase = 'Produkte/' . $encSeg($cat) . '/' . $encSeg($slug);

            $images = shop_collect_images($productFs, $webBase);

            $badge = null;
            if (preg_match('/\[(NEUWARE|NEU)\]/iu', $parsed['title'])) {
                $badge = 'NEUWARE';
            }

            $subtitle = '';
            if (isset($parsed['specs']['Hersteller'])) {
                $subtitle = $parsed['specs']['Hersteller'];
                if (isset($parsed['specs']['Modell'])) {
                    $subtitle .= ' · ' . $parsed['specs']['Modell'];
                }
            }

            $products[] = [
                'id' => $id,
                'category' => $cat,
                'folder' => $slug,
                'title' => $parsed['title'],
                'subtitle' => $subtitle,
                'description' => $parsed['description'],
                'price' => $parsed['price'],
                'badge' => $badge,
                'images' => $images,
                'features' => $parsed['features'],
                'specs' => $parsed['specs'],
            ];
        }
    }

    usort($products, static function (array $a, array $b): int {
        $c = strcasecmp($a['category'] ?? '', $b['category'] ?? '');
        if ($c !== 0) {
            return $c;
        }

        return strcasecmp($a['title'] ?? '', $b['title'] ?? '');
    });

    return $products;
}

api_json_out(['products' => shop_scan_produkte()]);
