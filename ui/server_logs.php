<?php
declare(strict_types=1);
$pageTitle='Server Logs'; $topNavSection='control'; $BODY_CLASS='hub-page';
require __DIR__.'/ui_bootstrap.php';
require __DIR__.'/tmpl/server_log_reader.php';

// Fixed LORKHAN service files; never accept a filesystem path from the browser.
$logSources=[
    ['id'=>'lorkhan_error','title'=>'Apache Logs (lorkhanserver-error.log)','path'=>'/var/log/apache2/lorkhanserver-error.log'],
    ['id'=>'lorkhan_core','title'=>'LORKHAN Log (lorkhan.log)','path'=>'/var/log/lorkhanserver/lorkhan.log'],
    ['id'=>'lorkhan_llm_output','title'=>'LLM Output (output_from_llm.log)','path'=>'/var/log/lorkhanserver/output_from_llm.log','special'=>'llm_output'],
    ['id'=>'lorkhan_llm_context','title'=>'LLM Context (context_sent_to_llm.log)','path'=>'/var/log/lorkhanserver/context_sent_to_llm.log','special'=>'llm_context'],
    ['id'=>'lorkhan_llm_context_fast','title'=>'LLM Context Fast (context_sent_to_llm_fast.log)','path'=>'/var/log/lorkhanserver/context_sent_to_llm_fast.log','special'=>'llm_context'],
    ['id'=>'lorkhan_plugin_output','title'=>'Plugin Output (output_to_plugin.log)','path'=>'/var/log/lorkhanserver/output_to_plugin.log'],
    ['id'=>'lorkhan_stt','title'=>'Speech-to-Text Log (stt.log)','path'=>'/var/log/lorkhanserver/stt.log'],
];

// Lazy panel fragment requested by the viewer script after the page shell loads.
if (isset($_GET['log_panel'])) {
    header('Cache-Control: no-store, no-cache, must-revalidate');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        http_response_code(405);
        echo '<div class="error-message" role="alert">Method not allowed.</div>';
        exit;
    }
    if ($_GET['log_panel'] !== 'lorkhan') {
        http_response_code(400);
        echo '<div class="error-message" role="alert">Unknown log panel.</div>';
        exit;
    }
    foreach ($logSources as $source) lorkhan_ui_log_section($source);
    exit;
}

// Download Logs targets a hidden frame on the DwemerDistro launcher, so allow only that origin as a frame.
$launcherOrigin='http://127.0.0.1:7135';
foreach (headers_list() as $sentHeader) {
    if (stripos($sentHeader,'Content-Security-Policy:')===0) header(str_replace("frame-src 'self'","frame-src 'self' ".$launcherOrigin,$sentHeader));
}
$additionalStylesheets=['server-logs.css?v='.(string)filemtime(__DIR__.'/css/server-logs.css')];
include __DIR__.'/tmpl/head.html'; if (!$embedded) include __DIR__.'/tmpl/navbar.php';
?>
<main class="server-logs-page" data-server-logs data-log-panel-url="<?= lorkhan_ui_h($webRoot.'/ui/server_logs.php?log_panel=lorkhan') ?>" data-launcher-origin="<?= lorkhan_ui_h($launcherOrigin) ?>">
    <div class="title-container">
        <h1>Server Logs</h1>
        <div class="toolbar-actions">
            <a class="refresh-button diagnostics-button" href="<?= lorkhan_ui_h($launcherOrigin) ?>/download-diagnostics" target="diagnosticsDownloadFrame" title="Generate the DwemerDistro Launcher diagnostic report and download it through your browser">
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M4 0h5.086A1.5 1.5 0 0 1 10.146.44l3.414 3.414A1.5 1.5 0 0 1 14 4.914V14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V2a2 2 0 0 1 2-2zm5 1.5V4a.5.5 0 0 0 .5.5h2.5L9 1.5zM5 7.5h6V9H5V7.5zm0 3h6V12H5v-1.5z"/></svg>
                <span>Download Logs</span>
            </a>
            <button class="refresh-button tab-refresh-button" type="button" title="Reload LORKHAN logs">
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 3a5 5 0 0 0-5 5H1l3.5 3.5L8 8H6a2 2 0 1 1 2 2v2a4 4 0 1 0-4-4H2a6 6 0 1 1 6 6v-2a4 4 0 0 0 0-8z"/></svg>
                <span>Refresh Logs</span>
            </button>
            <button class="refresh-button tab-timezone-button" type="button" title="Toggle UTC/local browser time">
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71V3.5z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16zm7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0z"/></svg>
                <span>Timezone: UTC</span>
            </button>
            <div class="toolbar-menu" data-toolbar-menu>
                <button class="refresh-button toolbar-menu-toggle" type="button" id="toolbarMenuButton-lorkhan" aria-haspopup="menu" aria-expanded="false" aria-controls="toolbarMenu-lorkhan" title="More LORKHAN log options">
                    <span>Other Logs</span>
                    <svg class="toolbar-menu-caret" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M3.5 5.5h9L8 11z"/></svg>
                </button>
                <div class="toolbar-menu-panel" id="toolbarMenu-lorkhan" role="menu" aria-labelledby="toolbarMenuButton-lorkhan" hidden>
                    <button class="toolbar-menu-item tab-download-button" type="button" role="menuitem">
                        <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 0a1 1 0 0 1 1 1v6h2.586l-2.293 2.293a1 1 0 0 1-1.414 0L5.586 7H8V1a1 1 0 0 1 1-1zM4 11h8a2 2 0 0 1 2 2v1a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-1a2 2 0 0 1 2-2z"/></svg>
                        <span>Download visible logs (.txt)</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div class="title-helper">Server, LLM, plugin output and speech-to-text logs. Each tail is limited to 256 KiB and 6,000 lines, with credentials redacted.</div>
    <div class="file-log-grid" data-log-grid aria-live="polite"></div>
</main>
<!-- Receives the launcher diagnostic report download so the viewer never navigates away. -->
<iframe name="diagnosticsDownloadFrame" title="Launcher diagnostics download target" tabindex="-1" aria-hidden="true" hidden></iframe>
<script defer src="<?= lorkhan_ui_h($webRoot) ?>/ui/js/server-logs.js?v=<?= filemtime(__DIR__.'/js/server-logs.js') ?>"></script>
<?php include __DIR__.'/tmpl/footer.html'; ?>
