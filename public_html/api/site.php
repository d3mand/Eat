<?php
declare(strict_types=1);
// Разрешава само безопасно форматиране на текст (без скриптове, връзки и външни ресурси).
function clean_rich_html(string $html): string {
    if (trim($html) === '' || strlen($html) > 60000) return '';
    if (!class_exists('DOMDocument')) return '<div>'.htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8').'</div>';
    $okTag = ['p','div','br','span','b','strong','i','em','u','h1','h2','h3'];
    $fonts = '(?:Manrope|Cormorant|Arial|Georgia|Times New Roman|Verdana|Courier New|serif|sans-serif|monospace)';
    $props = [
        'font-family' => '~^(?:["\']?'.$fonts.'["\']?\s*,?\s*)+$~i',
        'font-size' => '~^(?:[89]|[1-7]\d|80)px$~',
        'color' => '~^#[0-9a-fA-F]{3,8}$~',
        'background-color' => '~^#[0-9a-fA-F]{3,8}$~',
        'text-align' => '~^(?:left|right|center|justify)$~',
        'font-weight' => '~^(?:bold|normal|[1-9]00)$~',
        'font-style' => '~^(?:italic|normal)$~',
        'text-decoration' => '~^(?:underline|none)$~',
        'text-decoration-line' => '~^(?:underline|none)$~',
    ];
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $walk = function (DOMNode $n) use (&$walk, $okTag, $props) {
        foreach (iterator_to_array($n->childNodes) as $c) {
            if ($c instanceof DOMElement) {
                $tag = strtolower($c->tagName);
                if (in_array($tag, ['script','style','iframe','object','embed','svg','math','template'], true)) { $n->removeChild($c); continue; }
                $walk($c);
                if (!in_array($tag, $okTag, true)) { while ($c->firstChild) $n->insertBefore($c->firstChild, $c); $n->removeChild($c); continue; }
                $style = $c->getAttribute('style');
                foreach (iterator_to_array($c->attributes) as $at) $c->removeAttribute($at->name);
                $keep = [];
                foreach (explode(';', $style) as $d) {
                    if (!str_contains($d, ':')) continue;
                    [$k, $v] = array_map('trim', explode(':', $d, 2));
                    $k = strtolower($k);
                    if (isset($props[$k]) && preg_match($props[$k], $v)) $keep[] = "$k:$v";
                }
                if ($keep) $c->setAttribute('style', implode(';', $keep));
            } elseif (!($c instanceof DOMText)) $n->removeChild($c);
        }
    };
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) return '';
    $walk($body);
    $out = '';
    foreach ($body->childNodes as $c) $out .= $doc->saveHTML($c);
    return $out;
}

require __DIR__ . '/bootstrap.php';
try {
    $pdo = app_db();
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'POST') {
        require_admin(); require_csrf();
        $data = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($data)) api_json(400, ['success'=>false,'message'=>'Невалидни данни.']);
        if (($data['action'] ?? '') === 'reorder') {
            $st = $pdo->prepare('UPDATE menu_products SET sort_order=? WHERE id=?');
            $pdo->beginTransaction();
            foreach (array_values((array)($data['ids'] ?? [])) as $i => $id) if (valid_id($id)) $st->execute([$i, $id]);
            $pdo->commit();
        } elseif (($data['action'] ?? '') === 'email_field') {
            $pdo->prepare("INSERT INTO site_content (id,eyebrow,heading,intro,footer_note,show_email) VALUES (1,'','','',?,?) ON DUPLICATE KEY UPDATE show_email=VALUES(show_email)")
                ->execute([clean_string($data['footer_note'] ?? '',600), empty($data['show']) ? 0 : 1]);
        } else {
            $banner = is_string($data['banner'] ?? null) ? $data['banner'] : '';
            if ($banner !== '' && (strlen($banner) > 4200000 || !preg_match('~^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$~', $banner)))
                api_json(422, ['success'=>false,'message'=>'Невалидна или прекалено голяма снимка.']);
            $st = $pdo->prepare("INSERT INTO site_content (id,eyebrow,heading,intro,footer_note,banner,intro_html,intro_bg,intro_color,delivery_fee,min_order) VALUES (1,'','','',?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE footer_note=VALUES(footer_note), banner=VALUES(banner), intro_html=VALUES(intro_html), intro_bg=VALUES(intro_bg), intro_color=VALUES(intro_color), delivery_fee=VALUES(delivery_fee), min_order=VALUES(min_order)");
            $money = static fn($v) => is_numeric($v) && $v >= 0 && $v <= 1000 ? round((float)$v, 2) : null;
            $hex = static fn($v) => is_string($v) && preg_match('~^#[0-9a-fA-F]{6}$~', $v) ? $v : null;
            $st->execute([clean_string($data['footer_note'] ?? '',600), $banner, clean_rich_html((string)($data['intro_html'] ?? '')) ?: null, $hex($data['intro_bg'] ?? null), $hex($data['intro_color'] ?? null), $money($data['delivery_fee'] ?? null), $money($data['min_order'] ?? null)]);
        }
    } elseif ($method !== 'GET') api_json(405, ['success'=>false,'message'=>'Методът не е разрешен.']);
    $row = $pdo->query('SELECT footer_note,banner,show_email,intro_html,intro_bg,intro_color,delivery_fee,min_order FROM site_content WHERE id=1')->fetch();
    api_json(200, ['success'=>true,'content'=>$row ?: null]);
} catch (Throwable $e) {
    error_log('Site content error: '.$e->getMessage());
    api_json(500, ['success'=>false,'message'=>'Промените не бяха записани.']);
}
