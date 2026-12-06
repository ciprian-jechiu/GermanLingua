<?php
// Corectează testul de nivel, calculează nivelul și trimite verificarea detaliată pe email
// (doar școlii). Răspunsurile corecte stau pe server, în afara site-ului public:
// /home/<user>/gl-test-key.json
date_default_timezone_set('Europe/Chisinau');
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
function out($code, $data) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['ok' => false]);

$root = dirname($_SERVER['DOCUMENT_ROOT']);
$key = json_decode((string)@file_get_contents("$root/gl-test-key.json"), true);
if (!is_array($key)) out(500, ['ok' => false]);

$raw = file_get_contents('php://input');
if (strlen($raw) > 20000) out(413, ['ok' => false]);
$d = json_decode($raw, true);
if (!is_array($d)) out(400, ['ok' => false]);

function clean($v, $max) { return mb_substr(str_replace(["\r", "\n"], ' ', trim(is_string($v) ? $v : '')), 0, $max); }
$first = clean($d['firstName'] ?? '', 60);
$last  = clean($d['lastName'] ?? '', 60);
$email = clean($d['email'] ?? '', 120);
if (mb_strlen($first) < 2 || mb_strlen($last) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(400, ['ok' => false]);
$answers = is_array($d['answers'] ?? null) ? $d['answers'] : [];

// cel mult 6 teste pe oră de la aceeași adresă IP
$f = sys_get_temp_dir() . '/gl_test_' . md5($_SERVER['REMOTE_ADDR'] ?? 'x');
$hits = is_file($f) ? array_filter(explode(',', (string)file_get_contents($f)), fn($t) => (int)$t > time() - 3600) : [];
if (count($hits) >= 6) out(429, ['ok' => false]);
$hits[] = time();
@file_put_contents($f, implode(',', $hits));

// corectare
$levels = ['A1', 'A2', 'B1', 'B2', 'C1'];
$names = ['A1' => 'Început', 'A2' => 'Elementar', 'B1' => 'Mediu', 'B2' => 'Avansat', 'C1' => 'Expert'];
$per = [];
$mistakes = [];
$reached = -1;
$broken = false;
foreach ($levels as $li => $lvl) {
    $qs = $key[$lvl] ?? [];
    $correct = 0;
    foreach ($qs as $qi => $q) {
        $a = $answers[$li][$qi] ?? null;
        $a = is_numeric($a) ? (int)$a : null;
        if ($a === $q['answer']) { $correct++; continue; }
        $mistakes[] = [
            'level' => $lvl, 'q' => $q,
            'given' => ($a === null || $a < 0 || !isset($q['options'][$a])) ? 'Nu știu' : $q['options'][$a],
        ];
    }
    $total = count($qs);
    $pct = $total ? round($correct / $total * 100) : 0;
    $per[] = ['id' => $lvl, 'correct' => $correct, 'total' => $total, 'pct' => $pct];
    if (!$broken && $pct >= 60) $reached = $li; else $broken = true;
}
$level = $reached >= 0 ? $levels[$reached] : 'A0';
$levelName = $reached >= 0 ? $names[$level] : 'Începător';
$nextLvl = $levels[min($reached + 1, 4)];
$nextCourse = strtolower($nextLvl);

// email HTML
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$rows = '';
foreach ($per as $p) {
    $w = max(2, $p['pct']);
    $rows .= "<tr><td style='padding:8px 10px;font-weight:700'>{$p['id']}</td>"
        . "<td style='padding:8px 10px;width:100%'><div style='background:#f1e7d6;border-radius:99px;height:10px'><div style='background:#c4122f;border-radius:99px;height:10px;width:{$w}%'></div></div></td>"
        . "<td style='padding:8px 10px;white-space:nowrap;font-weight:700'>{$p['correct']}/{$p['total']}</td></tr>";
}
$mist = '';
foreach ($mistakes as $i => $m) {
    $q = $m['q'];
    $ctx = $q['context'] ? "<div style='background:#fff5da;border-left:4px solid #ffd25a;padding:10px 12px;margin:8px 0;border-radius:8px;font-size:14px'>{$h($q['context'])}</div>" : '';
    $mist .= "<div style='border:1px solid #eadfcf;border-radius:14px;padding:14px 16px;margin:0 0 12px;background:#fff'>"
        . "<div style='font-size:12px;color:#6b5d52;font-weight:700;text-transform:uppercase;letter-spacing:.06em'>{$m['level']} · {$h($q['type'])}</div>"
        . "<div style='font-size:16px;font-weight:700;margin:4px 0'>{$h($q['text'])}</div>$ctx"
        . "<div style='font-size:14px;margin-top:6px'>Răspunsul tău: <span style='color:#c4122f;font-weight:700'>{$h($m['given'])}</span></div>"
        . "<div style='font-size:14px'>Răspunsul corect: <span style='color:#1f8a4c;font-weight:700'>{$h($q['options'][$q['answer']])}</span></div>"
        . "<div style='font-size:14px;color:#4a3b30;margin-top:6px'>💡 {$h($q['explain'])}</div></div>";
}
if (!$mist) $mist = "<p style='font-size:15px'>Nicio greșeală — felicitări! 🎉</p>";
$intro = $reached >= 0
    ? "Ai nivelul <b>$level — $levelName</b>. Cel mai potrivit pas pentru tine este cursul <b>$nextLvl</b>."
    : "Ești la început de drum — cursul <b>A1</b> te ia de la zero, iar prima lecție este gratuită.";
$html = "<!doctype html><html><body style='margin:0;background:#fffaf0;font-family:Arial,Helvetica,sans-serif;color:#2d2018'>"
    . "<div style='max-width:640px;margin:0 auto;padding:24px 16px'>"
    . "<div style='font-size:20px;font-weight:800;letter-spacing:.03em'>GERMAN<span style='color:#c4122f'>LINGUA</span></div>"
    . "<div style='background:#2d2018;color:#fff;border-radius:20px;padding:28px 24px;margin:18px 0;text-align:center'>"
    . "<div style='color:#ffd25a;font-weight:700;font-size:13px;letter-spacing:.1em;text-transform:uppercase'>Rezultatul testului de nivel</div>"
    . "<div style='font-size:64px;font-weight:800;color:#ffd25a;line-height:1.1;margin:10px 0'>$level</div>"
    . "<div style='font-size:16px'>Bună, {$h($first)}! $intro</div></div>"
    . "<h2 style='font-size:18px;margin:24px 0 8px'>Scorul pe fiecare nivel</h2>"
    . "<table style='width:100%;border-collapse:collapse;background:#fff;border:1px solid #eadfcf;border-radius:14px'>$rows</table>"
    . "<h2 style='font-size:18px;margin:24px 0 8px'>Verificarea detaliată: greșelile tale (" . count($mistakes) . ")</h2>$mist"
    . "<div style='background:#fff5da;border:1px solid #ffd25a;border-radius:16px;padding:18px;margin-top:20px'>"
    . "<div style='font-size:17px;font-weight:700'>Grupe noi încep la fiecare 2 săptămâni</div>"
    . "<div style='font-size:15px;margin:6px 0 14px'>Prima lecție este gratuită. Răspunde la acest email sau scrie-ne și te înscriem.</div>"
    . "<a href='https://germanlingua.md/ro/courses/$nextCourse/' style='display:inline-block;background:#c4122f;color:#fff;text-decoration:none;font-weight:700;padding:12px 20px;border-radius:99px;margin:0 6px 6px 0'>Vreau la cursul $nextLvl</a>"
    . "<a href='https://wa.me/37368390114' style='display:inline-block;background:#fff;color:#2d2018;text-decoration:none;font-weight:700;padding:12px 20px;border-radius:99px;border:1px solid #eadfcf'>WhatsApp</a></div>"
    . "<p style='font-size:13px;color:#6b5d52;margin-top:20px'>GermanLingua · str. Serghei Lazo 40, et. 5, bir. 8, Chișinău · +373 683 90 114 · hallo@germanlingua.md</p>"
    . "</div></body></html>";

$enc = fn($s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
$headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n"
    . "From: " . $enc('GermanLingua') . " <hallo@germanlingua.md>\r\nReply-To: hallo@germanlingua.md\r\n";
// Elevul își vede nivelul pe ecran; rezultatul detaliat merge doar la școală.
$mailSent = false;

// copie către școală
$testLang = (($d['lang'] ?? '') === 'ru') ? 'rusă' : 'română';
$school = "<p style='font-family:Arial;font-size:15px'><b>Test de nivel completat</b><br>Limba paginii: $testLang<br>Nume: {$h($first)} {$h($last)}<br>Email: {$h($email)}<br>Nivel: <b>$level</b><br>Greșeli: " . count($mistakes) . " din 40</p>" . $html;
@mail('hallo@germanlingua.md', $enc("Test de nivel: $first $last — $level"), $school,
    "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: " . $enc('GermanLingua') . " <hallo@germanlingua.md>\r\nReply-To: $email\r\n",
    '-f hallo@germanlingua.md');

// statistici
@file_put_contents("$root/gl-events.csv",
    implode(';', [date('Y-m-d H:i:s'), 'level_test', '/test/', 'Test de nivel', $level]) . "\n", FILE_APPEND | LOCK_EX);

out(200, ['ok' => true, 'level' => $level, 'mailSent' => (bool)$mailSent]);
