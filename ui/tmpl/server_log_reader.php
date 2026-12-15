<?php
declare(strict_types=1);
// Server Logs reader ported from Dwemer-Dashboard ed079e1 distro_debugger.php and lib/lorkhan_logs.php.

/** Read a bounded tail without exposing an incomplete first line or invalid UTF-8. */
function lorkhan_ui_log_tail(string $path, int $maxBytes = 262144, int $maxLines = 6000): ?string
{
    if (!is_file($path) || !is_readable($path)) return null;
    $handle = @fopen($path, 'rb');
    if ($handle === false) return null;
    try {
        $size = fstat($handle)['size'] ?? 0;
        $truncated = $size > $maxBytes;
        if ($truncated) fseek($handle, -$maxBytes, SEEK_END);
        $text = stream_get_contents($handle, $maxBytes);
    } finally { fclose($handle); }
    if (!is_string($text)) return null;
    if ($truncated) $text = str_contains($text, "\n") ? substr($text, strpos($text, "\n") + 1) : '';
    $lines = preg_split('/\R/u', mb_scrub(rtrim($text, "\r\n"), 'UTF-8')) ?: [];
    return implode("\n", array_slice($lines, -$maxLines));
}

function lorkhan_ui_log_level(string $value): string
{
    $map = ['warning'=>'warn','warn'=>'warn','notice'=>'info','information'=>'info','info'=>'info','debug'=>'debug','trace'=>'trace',
        'critical'=>'error','crit'=>'error','fatal'=>'error','alert'=>'error','emerg'=>'error','emergency'=>'error','error'=>'error'];
    return $map[strtolower(trim($value))] ?? '';
}

function lorkhan_ui_log_php_level(string $value): string
{
    $severity = strtolower(trim($value));
    if (str_contains($severity, 'fatal') || str_contains($severity, 'parse') || str_contains($severity, 'error')) return 'error';
    if (str_contains($severity, 'warning') || str_contains($severity, 'deprecated')) return 'warn';
    if (str_contains($severity, 'notice') || str_contains($severity, 'strict')) return 'info';
    return lorkhan_ui_log_level($severity);
}

/** Recognise a line that starts a new timestamp/level entry; other lines continue the previous entry. */
function lorkhan_ui_log_start_line(string $line): ?array
{
    $entry = static fn(string $timestamp, string $level, string $message): array
        => ['timestamp'=>trim($timestamp), 'level'=>$level, 'message'=>$message === '' ? $line : $message];
    if (preg_match('/^\[(.*?)\]\s+\[(TRACE|DEBUG|INFO|WARN|WARNING|ERROR)\]\s*(.*)$/i', $line, $m) === 1) {
        return $entry($m[1], lorkhan_ui_log_level($m[2]), trim($m[3]));
    }
    if (preg_match('/^\[(\d{2}-[A-Za-z]{3}-\d{4}\s+\d{2}:\d{2}:\d{2}(?:\s+(?:UTC|Z|[+\-]\d{2}:?\d{2}|[A-Z]{2,5}))?)\]\s+PHP\s+([^:]+):\s*(.*)$/i', $line, $m) === 1) {
        $message = 'PHP '.trim($m[2]).':'.(trim($m[3]) !== '' ? ' '.trim($m[3]) : '');
        return $entry($m[1], lorkhan_ui_log_php_level($m[2]), $message);
    }
    if (preg_match('/^\[([^\]]+)\]\s+\[([^\]]+)\](?:\s+\[[^\]]+\])?\s*(.*)$/', $line, $m) === 1) {
        $parts = explode(':', strtolower(trim($m[2])));
        return $entry($m[1], lorkhan_ui_log_level(trim(end($parts) ?: $m[2])), trim($m[3]));
    }
    if (preg_match('/^\[([A-Za-z][^\]]*)\]\s*(.*)$/', $line, $m) === 1) {
        $token = trim($m[1]);
        $message = trim($m[2]);
        $level = lorkhan_ui_log_level($token);
        if ($level === '') $message = '['.$token.']'.($message !== '' ? ' '.$message : '');
        return $entry('', $level, $message);
    }
    $time = '(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:\s*(?:UTC|Z|[+\-]\d{2}:?\d{2}|[A-Z]{2,5}))?)';
    if (preg_match('/^'.$time.'\s+(TRACE|DEBUG|INFO|WARN(?:ING)?|ERROR|CRIT(?:ICAL)?|FATAL)\b\s*(.*)$/i', $line, $m) === 1) {
        return $entry($m[1], lorkhan_ui_log_level($m[2]), trim($m[3]));
    }
    if (preg_match('/^'.$time.'$/i', $line, $m) === 1) return ['timestamp'=>trim($m[1]), 'level'=>'', 'message'=>''];
    return null;
}

/** Group raw lines into timestamp/level/message entries in file order. */
function lorkhan_ui_log_entries(array $lines): array
{
    $entries = [];
    foreach ($lines as $line) {
        $line = trim((string) $line);
        if ($line === '') continue;
        $start = lorkhan_ui_log_start_line($line);
        if ($start !== null) { $entries[] = $start; continue; }
        $last = count($entries) - 1;
        if ($last >= 0 && $entries[$last]['level'] === '' && preg_match('/^(TRACE|DEBUG|INFO|WARN(?:ING)?|ERROR|CRIT(?:ICAL)?|FATAL)$/i', $line) === 1) {
            $entries[$last]['level'] = lorkhan_ui_log_level($line);
            continue;
        }
        if ($last >= 0 && ($entries[$last]['timestamp'] !== '' || $entries[$last]['level'] !== '')) {
            $entries[$last]['message'] = $entries[$last]['message'] === '' ? $line : $entries[$last]['message']."\n".$line;
            continue;
        }
        $level = preg_match('/\b(TRACE|DEBUG|INFO|WARN(?:ING)?|ERROR|CRIT(?:ICAL)?|FATAL)\b/i', $line, $m) === 1 ? lorkhan_ui_log_level($m[1]) : '';
        $entries[] = ['timestamp'=>'', 'level'=>$level, 'message'=>$line];
    }
    return $entries;
}

/** Convert a recorded timestamp to UTC ISO 8601 for the browser time toggle; null when unparseable. */
function lorkhan_ui_log_iso(string $timestamp): ?string
{
    $value = trim($timestamp);
    if ($value === '') return null;
    $zone = new DateTimeZone(date_default_timezone_get() ?: 'UTC');
    foreach (['Y-m-d H:i:s.u', 'Y-m-d H:i:s', 'd-M-Y H:i:s T', 'd-M-Y H:i:s', 'Y-m-d\TH:i:s.uP', 'Y-m-d\TH:i:sP',
        'D M d H:i:s.u Y', 'D M d H:i:s Y', DateTimeInterface::RFC3339, DateTimeInterface::ATOM] as $format) {
        $date = DateTime::createFromFormat($format, $value, $zone);
        if ($date instanceof DateTime) return $date->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    }
    $parsed = strtotime($value);
    return $parsed === false ? null : gmdate(DATE_ATOM, $parsed);
}

/** Find the NPC a context or output block was generated for, from LORKHAN prompt and response shapes. */
function lorkhan_ui_log_npc_name(string $content, string $mode): string
{
    $patterns = ["/'npc_name'\\s*=>\\s*'((?:\\\\.|[^'])+)'/"];
    if ($mode === 'llm_output') {
        array_push($patterns, '/"npc_name"\s*:\s*"((?:\\\\.|[^"])*)"/', '/"character"\s*:\s*"((?:\\\\.|[^"])*)"/', "/'character'\\s*=>\\s*'((?:\\\\.|[^'])+)'/");
    } else {
        $patterns[] = '/\bDialogue turn for ([^.\r\n]+)\./i';
    }
    array_push($patterns, '/<npc_name>\s*([^<]+?)\s*<\/npc_name>/i', '/\bNPC:\s*([^\r\n<]+?)\s*(?:\r?\n|$)/');
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $content, $m) !== 1) continue;
        $name = trim(preg_replace('/\s+/', ' ', trim(strip_tags($m[1]))) ?? '');
        $name = trim(stripcslashes($name), " \t\n\r\0\x0B\"',");
        if ($name !== '') return $name;
    }
    return '';
}

/** Split context logs into "timestamp / = / payload / =" blocks, newest first. */
function lorkhan_ui_log_context_blocks(array $lines): array
{
    $blocks = [];
    $timestamp = '';
    $content = [];
    $inPayload = false;
    $push = static function () use (&$blocks, &$timestamp, &$content): void {
        $text = rtrim(implode("\n", $content), "\r\n");
        if ($timestamp !== '' && $text !== '') $blocks[] = ['timestamp'=>$timestamp, 'content'=>$text, 'npc_name'=>lorkhan_ui_log_npc_name($text, 'llm_context')];
    };
    foreach ($lines as $raw) {
        $line = rtrim((string) $raw, "\r\n");
        $trimmed = trim($line);
        if ($trimmed === '=') {
            if ($timestamp === '') continue;
            if (!$inPayload) { $inPayload = true; continue; }
            $push();
            $timestamp = ''; $content = []; $inPayload = false;
            continue;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+\-]\d{2}:\d{2})$/', $trimmed) === 1) {
            if ($content !== []) $push();
            $timestamp = $trimmed; $content = []; $inPayload = false;
            continue;
        }
        if ($timestamp !== '' && $inPayload) $content[] = $line;
    }
    if ($content !== []) $push();
    usort($blocks, static fn(array $a, array $b): int => (strtotime($b['timestamp']) ?: 0) <=> (strtotime($a['timestamp']) ?: 0));
    return $blocks;
}

/** Split output logs into "== time START ... == time END" blocks, newest first. */
function lorkhan_ui_log_output_blocks(array $lines): array
{
    $blocks = [];
    $block = null;
    $time = '\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+\-]\d{2}:\d{2})';
    $push = static function (?array $block) use (&$blocks): void {
        $text = trim(implode("\n", $block['content'] ?? []), "\r\n");
        if ($text === '') return;
        $block['npc_name'] = lorkhan_ui_log_npc_name($text, 'llm_output');
        $blocks[] = $block;
    };
    foreach ($lines as $raw) {
        $line = rtrim((string) $raw, "\r\n");
        $trimmed = trim($line);
        if ($trimmed === '' || $trimmed === '==') continue;
        if (preg_match('/^(?:==\s+)?('.$time.')\s+START\b.*$/i', $trimmed, $m) === 1) {
            if ($block !== null) $push($block);
            $block = ['start_time'=>$m[1], 'end_time'=>'', 'content'=>[]];
            continue;
        }
        if (preg_match('/^(?:==\s+)?('.$time.')\s+END\b.*$/i', $trimmed, $m) === 1) {
            if ($block !== null) { $block['end_time'] = $m[1]; $push($block); }
            $block = null;
            continue;
        }
        if ($block !== null) $block['content'][] = $line;
    }
    if ($block !== null) $push($block);
    usort($blocks, static fn(array $a, array $b): int => (strtotime($b['start_time']) ?: 0) <=> (strtotime($a['start_time']) ?: 0));
    return $blocks;
}

function lorkhan_ui_log_time_html(string $timestamp): string
{
    $timestamp = trim($timestamp);
    if ($timestamp === '') return '<span class="time-value">Unknown time</span>';
    $iso = lorkhan_ui_log_iso($timestamp);
    if ($iso === null) return '<span class="time-value">'.lorkhan_ui_h($timestamp).'</span>';
    return '<span class="time-value" data-utc="'.lorkhan_ui_h($iso).'">'.lorkhan_ui_h($timestamp).' UTC</span>';
}

/** Render one collapsible LLM context or output block with its copy control. */
function lorkhan_ui_log_llm_block(string $classes, string $title, string $times, string $body, bool $timeOnly): void
{
    $copyIcon = '<svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M2.5 1A1.5 1.5 0 0 0 1 2.5v8A1.5 1.5 0 0 0 2.5 12H3V2.5A1.5 1.5 0 0 1 4.5 1h-2z"/><path d="M4.5 2A1.5 1.5 0 0 0 3 3.5v10A1.5 1.5 0 0 0 4.5 15h8a1.5 1.5 0 0 0 1.5-1.5v-10A1.5 1.5 0 0 0 12.5 2h-8zm0 1h8a.5.5 0 0 1 .5.5v10a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-10a.5.5 0 0 1 .5-.5z"/></svg>';
    echo '<details class="log-entry llm-block llm-collapsible'.$classes.'"><summary class="llm-summary">';
    if ($timeOnly) {
        echo '<div class="llm-summary-main llm-summary-main-time-only"><div class="llm-summary-title llm-summary-title-time">'.$times.'</div></div>';
    } else {
        echo '<div class="llm-summary-main"><div class="llm-summary-title">'.lorkhan_ui_h($title).'</div><div class="llm-summary-subtitle">'.$times.'</div></div>';
    }
    echo '<span class="llm-summary-chevron" aria-hidden="true"></span></summary><div class="llm-block-body">';
    echo '<div class="llm-block-tools"><button type="button" class="copy-llm-btn" title="Copy to clipboard" aria-label="Copy log block">'.$copyIcon.'</button></div>';
    echo $body.'</div></details>';
}

/** Render one fixed server log source as a searchable, filterable card plus its expanded-view modal. */
function lorkhan_ui_log_section(array $source): void
{
    $id = (string) $source['id'];
    $title = (string) $source['title'];
    $path = (string) $source['path'];
    $special = (string) ($source['special'] ?? '');
    $isContext = $special === 'llm_context';
    $isOutput = $special === 'llm_output';
    $exists = is_file($path);
    $tail = $exists ? lorkhan_ui_log_tail($path) : null;
    $readable = $tail !== null;
    $lines = $readable ? (preg_split('/\R/u', (string) \LorkhanServer\Security\Redactor::value($tail)) ?: []) : [];
    $items = match (true) {
        $isContext => lorkhan_ui_log_context_blocks($lines),
        $isOutput => lorkhan_ui_log_output_blocks($lines),
        default => array_reverse(lorkhan_ui_log_entries($lines)),
    };

    echo '<section class="log-section"><div class="section-header"><h2>'.lorkhan_ui_h($title).'</h2>';
    echo '<button class="expand-button" type="button" data-source="'.$id.'_container" data-modal="'.$id.'_modal" title="Expand" aria-label="Expand '.lorkhan_ui_h($title).'">';
    echo '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 14H5v5h5v-2H7v-3zm-2-4h2V7h3V5H5v5zm12 7h-3v2h5v-5h-2v3zM14 5v2h3v3h2V5h-5z"/></svg></button></div>';
    echo '<div class="source-meta">Source: <code>'.lorkhan_ui_h($path).'</code></div>';
    echo '<div class="search-container"><input class="search-input" type="text" aria-label="Search '.lorkhan_ui_h($title).'" placeholder="Search in '.lorkhan_ui_h($title).'..." data-target="'.$id.'_container"></div>';
    if ($special !== '') {
        echo '<div class="llm-section-controls"><button class="filter-btn llm-section-btn" type="button" data-target="'.$id.'_container" data-details-action="open">Open all</button>';
        echo '<button class="filter-btn llm-section-btn" type="button" data-target="'.$id.'_container" data-details-action="close">Collapse all</button></div>';
    } else {
        echo '<div class="log-filter-container"><div class="filter-header">Filter by Level:</div><div class="filter-controls">';
        echo '<button class="filter-btn filter-btn-sm" type="button" data-action="all" data-container="'.$id.'">All</button>';
        echo '<button class="filter-btn filter-btn-sm" type="button" data-action="none" data-container="'.$id.'">None</button></div>';
        foreach (['error', 'warn', 'info', 'debug', 'trace'] as $level) {
            echo '<label class="filter-checkbox"><input type="checkbox" class="level-filter" data-container="'.$id.'" data-level="'.$level.'"'.(in_array($level, ['error', 'warn'], true) ? ' checked' : '').'>';
            echo '<span class="filter-badge '.$level.'-badge">'.strtoupper($level).' <span class="level-count" id="'.$id.'_'.$level.'_count">0</span></span></label>';
        }
        echo '</div>';
    }

    echo '<div class="log-container" id="'.$id.'_container" data-level-filter="'.($special === '' ? '1' : '0').'">';
    if (!$exists) {
        echo '<div class="info-message">Log file does not exist yet.<div class="checked-paths"><span>Checked paths:</span><code>'.lorkhan_ui_h($path).'</code></div></div>';
    } elseif (!$readable) {
        echo '<div class="error-message">Log file is not readable: <code>'.lorkhan_ui_h($path).'</code></div>';
    } elseif ($items === []) {
        echo '<div class="info-message">Log is empty ('.(int) @filesize($path).' bytes).</div>';
    } elseif ($isContext) {
        $timeOnly = $id === 'lorkhan_llm_context_fast';
        foreach ($items as $block) {
            lorkhan_ui_log_llm_block('', $block['npc_name'] ?: 'Unknown NPC', lorkhan_ui_log_time_html($block['timestamp']),
                '<div class="log-message"><pre class="llm-content llm-copy-content">'.lorkhan_ui_h(trim($block['content'])).'</pre></div>', $timeOnly);
        }
    } elseif ($isOutput) {
        foreach ($items as $block) {
            $body = '';
            foreach ($block['content'] as $line) {
                if (trim($line) !== '') $body .= '<div class="llm-output-line llm-copy-content">'.lorkhan_ui_h(trim($line)).'</div>';
            }
            $times = lorkhan_ui_log_time_html($block['start_time']);
            if ($block['end_time'] !== '') $times .= '<span class="time-separator">&rarr;</span>'.lorkhan_ui_log_time_html($block['end_time']);
            lorkhan_ui_log_llm_block(' llm-output-block', $block['npc_name'] ?: 'Unknown NPC', $times, '<div class="log-message llm-output-message">'.$body.'</div>', false);
        }
    } else {
        foreach ($items as $entry) {
            $level = $entry['level'];
            echo '<div class="log-entry'.($level !== '' ? ' '.$level.'-level" data-level="'.$level : '').'">';
            if ($entry['timestamp'] !== '') {
                $iso = lorkhan_ui_log_iso($entry['timestamp']);
                echo $iso !== null
                    ? '<div class="timestamp" data-utc="'.lorkhan_ui_h($iso).'">'.lorkhan_ui_h($entry['timestamp']).' UTC</div>'
                    : '<div class="timestamp">'.lorkhan_ui_h($entry['timestamp']).'</div>';
            }
            if ($level !== '') echo '<div class="log-level">'.strtoupper($level).'</div>';
            echo '<div class="log-message">'.lorkhan_ui_h($entry['message']).'</div></div>';
        }
    }
    echo '</div></section>';

    echo '<div id="'.$id.'_modal" class="log-modal" role="dialog" aria-modal="true" aria-labelledby="'.$id.'_modal_title"><div class="log-modal-content">';
    echo '<div class="log-modal-header"><h2 class="log-modal-title" id="'.$id.'_modal_title">'.lorkhan_ui_h($title).'</h2>';
    echo '<button class="close-modal" type="button" data-close-modal="'.$id.'_modal" aria-label="Close expanded log">&times;</button></div>';
    echo '<div class="modal-search-container"><input type="text" class="modal-search-input" aria-label="Search expanded '.lorkhan_ui_h($title).'" placeholder="Search in '.lorkhan_ui_h($title).'..." data-target="'.$id.'_modal_content"></div>';
    echo '<div class="log-modal-body"><div id="'.$id.'_modal_content"></div></div></div></div>';
}
