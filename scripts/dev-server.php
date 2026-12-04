<?php
/**
 * ZPTE 本地开发服务器（scripts/dev-server.php）
 *
 * 单文件双形态：
 *   - CLI 形态：解析参数 → 拉起 PHP 内置 HTTP 服务器（本文件作为 router 复用）；
 *   - router 形态（cli-server SAPI）：静态文件直出 / 模板渲染 / 热刷新探针。
 *
 * 用法：
 *   php scripts/dev-server.php --tpl-dir <模板根目录> [--doc-root <静态目录>]
 *       [--host 127.0.0.1] [--port 8080] [--entry index.htm] [--engine <Template.php 路径>]
 *   示例：php scripts/dev-server.php --tpl-dir ./templates --doc-root ./public
 *
 * 行为：
 *   - 路径命中静态目录文件 → 直接由内置服务器返回（router 返回 false）；
 *   - 其他路径 → 渲染入口模板（?tpl=<名> 可临时切换模板，禁止越出 tplDir）；
 *     渲染输出注入热刷新探针（轮询 /__zpte/hot，模板变更自动 location.reload）；
 *   - /__zpte/hot?h=<hash> → 模板树指纹（md5(名字|大小|mtime) 汇总）JSON；
 *   - 渲染异常 → 独立错误页（类名/消息/行号，HTML 转义；引擎 halt 的输出直通）；
 *   - 编译缓存放在系统临时目录 zpte-devserver-cache（不污染工作区）。
 *
 * 安全边界（开发工具，非生产服务器）：
 *   - 默认绑定 127.0.0.1；--host 0.0.0.0 需显式指定；
 *   - tplDir/docRoot 必须为已存在的绝对路径；?tpl 参数经 realpath 校验不得越出 tplDir；
 *   - 错误页仅展示异常类名/消息/位置（开发期诊断信息，配合 tpl_debug 使用）。
 *
 * 退出码：0 = 正常退出；1 = 参数/环境错误；服务器被 Ctrl-C 中断视为正常。
 */

if (defined('ZPTE_DEVSERVER_LIB')) {
    return; // 测试/库形态：只定义函数，不执行任何入口逻辑
}

/* ------------------------------------------------------------------ */
/* 库函数（测试可直接消费；CLI/router 两形态共用）                      */
/* ------------------------------------------------------------------ */

/**
 * 从环境变量读取 router 配置（CLI 形态 putenv 写入，子进程继承）
 * @return array|null {tplDir,docRoot,entry} 配置非法返回 null
 */
function zpte_devserver_conf_from_env()
{
    $raw = getenv('ZPTE_DEVSERVER_CONF');
    if ($raw === false || $raw === '') {
        return null;
    }
    $conf = json_decode($raw, true);
    if (!is_array($conf)) {
        return null;
    }
    foreach (array('tplDir', 'docRoot') as $need) {
        if (!isset($conf[$need]) || !is_string($conf[$need]) || !is_dir($conf[$need])) {
            return null;
        }
    }
    $entry = isset($conf['entry']) && is_string($conf['entry']) && $conf['entry'] !== ''
        ? $conf['entry']
        : 'index.htm';
    if (strpos($entry, '..') !== false || strpos($entry, "\0") !== false) {
        return null;
    }
    return array(
        'tplDir' => rtrim($conf['tplDir'], '/\\'),
        'docRoot' => rtrim($conf['docRoot'], '/\\'),
        'entry' => $entry,
    );
}

/**
 * 模板树指纹：递归汇总（名字|大小|mtime）→ md5
 * 上限 5000 文件（超出截断，指纹仍稳定）；目录不存在返回空串。
 * @param string $tplDir 模板根目录
 * @return string md5 指纹
 */
function zpte_devserver_tpl_hash($tplDir)
{
    if (!is_dir($tplDir)) {
        return '';
    }
    $parts = array();
    $count = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tplDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $name = $file->getFilename();
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $isZpte = ($ext === 'zpte') || (strpos($name, '.zpte.') !== false);
        if (!$isZpte && !in_array($ext, array('htm', 'html'), true)) {
            continue;
        }
        $count += 1;
        if ($count > 5000) {
            break;
        }
        $parts[] = str_replace('\\', '/', $file->getPathname()) . '|' . $file->getSize() . '|' . $file->getMTime();
    }
    return md5(implode("\n", $parts));
}

/**
 * 引擎定位：ZPTE_ENGINE_PATH 环境变量 → 仓库相邻布局（../php-template-engine）
 * @return string|null Template.php 绝对路径
 */
function zpte_devserver_engine_path()
{
    $env = getenv('ZPTE_ENGINE_PATH');
    if ($env !== false && $env !== '' && is_file($env)) {
        return $env;
    }
    $candidate = dirname(__DIR__) . '/../php-template-engine/Template.php';
    if (is_file($candidate)) {
        return $candidate;
    }
    $local = dirname(__DIR__) . '/Template.php'; // dev-server 复制进项目时的相邻布局
    if (is_file($local)) {
        return $local;
    }
    return null;
}

/**
 * 渲染模板并注入热刷新探针
 *
 * @param array $conf {tplDir,docRoot,entry}
 * @param string $name 模板名（tplDir 相对路径）
 * @return array {status:int, body:string, contentType:string}
 */
function zpte_devserver_render($conf, $name)
{
    // 模板名白名单：禁绝对路径/目录穿越/NUL；realpath 须落在 tplDir 内
    if (strpos($name, "\0") !== false || strpos($name, '..') !== false) {
        return array('status' => 403, 'body' => zpte_devserver_error_page('非法模板名', '模板名不得包含目录穿越序列：' . $name, ''), 'contentType' => 'text/html; charset=utf-8');
    }
    $full = $conf['tplDir'] . '/' . ltrim(str_replace('\\', '/', $name), '/');
    $real = @realpath($full);
    $realTplDir = @realpath($conf['tplDir']);
    if ($real === false || $realTplDir === false || strncmp($real, $realTplDir, strlen($realTplDir)) !== 0) {
        return array('status' => 404, 'body' => zpte_devserver_error_page('模板不存在', 'tplDir 内找不到模板：' . $name, ''), 'contentType' => 'text/html; charset=utf-8');
    }

    $enginePath = zpte_devserver_engine_path();
    if ($enginePath === null) {
        return array('status' => 500, 'body' => zpte_devserver_error_page('引擎缺失', '找不到 Template.php：设置 ZPTE_ENGINE_PATH 或将 dev-server.php 放在引擎相邻目录。', ''), 'contentType' => 'text/html; charset=utf-8');
    }
    $cacheDir = rtrim(sys_get_temp_dir(), '/\\') . '/zpte-devserver-cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0777, true);
    }

    $relName = str_replace('\\', '/', substr($real, strlen($realTplDir) + 1));
    $hash = zpte_devserver_tpl_hash($conf['tplDir']);

    require_once $enginePath;
    // 独立运行（非 composer 自动加载）时补齐常用插件：内置 + filters（渲染预览最常用）
    $engineDir = dirname($enginePath);
    foreach (array('builtin.php', 'filters.php') as $plugin) {
        if (is_file($engineDir . '/plugins/' . $plugin)) {
            require_once $engineDir . '/plugins/' . $plugin;
        }
    }
    try {
        $engine = new Zandy_Template_Engine(array(
            'tplDir' => $realTplDir,
            'cacheDir' => $cacheDir,
        ));
        ob_start();
        echo $engine->outString($relName, array());
        $html = ob_get_clean();
        $html = zpte_devserver_inject_hot($html, $hash);
        return array('status' => 200, 'body' => $html, 'contentType' => 'text/html; charset=utf-8');
    } catch (Exception $e) { // PHP 5.6 兼容
        return array('status' => 200, 'body' => zpte_devserver_error_page(get_class($e), $e->getMessage(), $e->getFile() . ':' . $e->getLine()), 'contentType' => 'text/html; charset=utf-8');
    }
}

/**
 * </body> 前注入热刷新探针（无 </body> 则附加在尾部）
 * @param string $html 渲染输出
 * @param string $hash 当前模板树指纹
 * @return string 注入后的 HTML
 */
function zpte_devserver_inject_hot($html, $hash)
{
    $hashSafe = preg_match('/^[0-9a-f]{32}$/', $hash) ? $hash : '';
    $snippet = '<script data-zpte-hot>(function(){var h="' . $hashSafe . '";'
        . 'function poll(){fetch("/__zpte/hot?h="+h).then(function(r){return r.json();}).then(function(j){'
        . 'if(j.reload){location.reload();}else{setTimeout(poll,1000);}})'
        . '.catch(function(){setTimeout(poll,3000);});}'
        . 'setTimeout(poll,1000);})();</script>';
    $pos = strripos($html, '</body>');
    if ($pos !== false) {
        return substr($html, 0, $pos) . $snippet . substr($html, $pos);
    }
    return $html . $snippet;
}

/**
 * 独立错误页（开发期诊断；全部值 HTML 转义）
 * @param string $title 标题（异常类名等）
 * @param string $message 消息
 * @param string $loc 位置（file:line）
 * @return string HTML
 */
function zpte_devserver_error_page($title, $message, $loc)
{
    $e = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }; // 转义助手（5.6+ 闭包）
    $html  = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>ZPTE DevServer — 错误</title></head>';
    $html .= '<body style="background:#0b1020;color:#e2e8f0;font:14px/1.7 ui-monospace,Menlo,Consolas,monospace;margin:0;">';
    $html .= '<div style="max-width:860px;margin:48px auto;padding:20px 28px;border:1px solid #dc2626;border-radius:10px;background:#160f14;">';
    $html .= '<h1 style="color:#f87171;font-size:18px;margin:0 0 12px 0;">⚠ ' . $e($title) . '</h1>';
    $html .= '<pre style="white-space:pre-wrap;word-break:break-all;margin:0 0 12px 0;">' . $e($message) . '</pre>';
    if ($loc !== '') {
        $html .= '<div style="color:#94a3b8;">位置：' . $e($loc) . '</div>';
    }
    $html .= '<div style="color:#64748b;margin-top:16px;font-size:12px;">ZPTE DevServer 开发错误页 —— 修正模板后页面会随热刷新探针自动重载。</div>';
    $html .= '</div></body></html>';
    return $html;
}

/* ------------------------------------------------------------------ */
/* router 形态（cli-server SAPI）                                       */
/* ------------------------------------------------------------------ */

if (php_sapi_name() === 'cli-server') {
    $conf = zpte_devserver_conf_from_env();
    if ($conf === null) {
        header('Content-Type: text/plain; charset=utf-8');
        http_response_code(500);
        echo "ZPTE DevServer 配置缺失或非法（ZPTE_DEVSERVER_CONF）\n";
        exit(1);
    }
    $path = isset($_SERVER['REQUEST_URI']) ? parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '/';

    if ($path === '/__zpte/hot') {
        header('Content-Type: application/json; charset=utf-8');
        $clientHash = isset($_GET['h']) ? (string)$_GET['h'] : '';
        $current = zpte_devserver_tpl_hash($conf['tplDir']);
        header('Cache-Control: no-store');
        echo json_encode(array(
            'hash' => $current,
            'reload' => ($clientHash !== '' && $current !== $clientHash),
        ));
        return true;
    }

    // 静态文件：docRoot 内存在同名文件 → 交给内置服务器（返回 false）
    $static = $conf['docRoot'] . '/' . ltrim($path, '/');
    if ($path !== '/' && is_file($static)) {
        return false;
    }

    // 模板渲染：?tpl= 临时切换（白名单校验在 render 内）
    $name = $conf['entry'];
    if (isset($_GET['tpl']) && is_string($_GET['tpl']) && $_GET['tpl'] !== '') {
        $name = $_GET['tpl'];
    }
    $out = zpte_devserver_render($conf, $name);
    http_response_code($out['status']);
    header('Content-Type: ' . $out['contentType']);
    header('Cache-Control: no-store');
    echo $out['body'];
    return true;
}

/* ------------------------------------------------------------------ */
/* CLI 形态                                                             */
/* ------------------------------------------------------------------ */

/**
 * 打印用法（STDERR）并以给定退出码结束
 * @param int $code 退出码
 * @return void
 */
function zpte_devserver_usage($code)
{
    fwrite(STDERR, "用法：php scripts/dev-server.php --tpl-dir <模板根目录> [选项]\n"
        . "  --tpl-dir <目录>   模板根目录（必填，绝对路径）\n"
        . "  --doc-root <目录>  静态文件目录（默认与模板目录相同）\n"
        . "  --entry <文件>     入口模板名（默认 index.htm）\n"
        . "  --host <地址>      监听地址（默认 127.0.0.1）\n"
        . "  --port <端口>      监听端口（默认 8080）\n"
        . "  --engine <文件>    引擎 Template.php 路径（缺省自动定位相邻仓库）\n"
        . "  -h / --help        显示本帮助\n");
    exit($code);
}

$args = array_slice($argv, 1);
$opts = array('host' => '127.0.0.1', 'port' => 8080, 'entry' => 'index.htm');
$docRoot = null;
for ($i = 0; $i < count($args); $i++) {
    $arg = $args[$i];
    if ($arg === '-h' || $arg === '--help') {
        zpte_devserver_usage(0);
    }
    if (strpos($arg, '--') !== 0) {
        fwrite(STDERR, "无法识别的参数：{$arg}\n");
        zpte_devserver_usage(1);
    }
    $name = substr($arg, 2);
    if ($i + 1 >= count($args)) {
        fwrite(STDERR, "参数 {$arg} 缺少值\n");
        zpte_devserver_usage(1);
    }
    $value = $args[++$i];
    if ($name === 'doc-root') {
        $docRoot = $value;
        continue;
    }
    if (!isset($opts[$name])) {
        $opts[$name] = $value;
        continue;
    }
    $opts[$name] = $value;
}
if (!isset($opts['tpl-dir'])) {
    fwrite(STDERR, "缺少必填参数 --tpl-dir\n");
    zpte_devserver_usage(1);
}
$opts['tpl-dir'] = rtrim($opts['tpl-dir'], '/\\');
if (!is_dir($opts['tpl-dir'])) {
    fwrite(STDERR, "模板目录不存在：{$opts['tpl-dir']}\n");
    exit(1);
}
if ($docRoot === null) {
    $docRoot = $opts['tpl-dir'];
} else {
    $docRoot = rtrim($docRoot, '/\\');
    if (!is_dir($docRoot)) {
        fwrite(STDERR, "静态目录不存在：{$docRoot}\n");
        exit(1);
    }
}
if (isset($opts['engine'])) {
    putenv('ZPTE_ENGINE_PATH=' . $opts['engine']);
}
$conf = array('tplDir' => $opts['tpl-dir'], 'docRoot' => $docRoot, 'entry' => $opts['entry']);
putenv('ZPTE_DEVSERVER_CONF=' . json_encode($conf));

$addr = $opts['host'] . ':' . (string)$opts['port'];
fwrite(STDERR, "ZPTE DevServer 启动\n"
    . "  地址：http://{$addr}/\n"
    . "  模板目录：{$conf['tplDir']}\n"
    . "  静态目录：{$conf['docRoot']}\n"
    . "  入口模板：{$conf['entry']}（?tpl=<名> 可临时切换）\n"
    . "  Ctrl-C 停止\n");

$cmd = escapeshellarg(PHP_BINARY) . ' -S ' . escapeshellarg($addr)
    . ' -t ' . escapeshellarg($conf['docRoot'])
    . ' ' . escapeshellarg(__FILE__);
$proc = proc_open($cmd, array(), $pipes);
if (!is_resource($proc)) {
    fwrite(STDERR, "内置服务器启动失败：{$cmd}\n");
    exit(1);
}

// Ctrl-C / kill → 先停子进程（有 pcntl 的平台；Windows 无 pcntl 依赖进程组回收）
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    $terminate = function () use ($proc) {
        if (is_resource($proc)) {
            proc_terminate($proc);
            proc_close($proc);
        }
        exit(0);
    };
    pcntl_signal(SIGINT, $terminate);
    pcntl_signal(SIGTERM, $terminate);
}

while (is_resource($proc)) {
    $status = proc_get_status($proc);
    if (!$status['running']) {
        $code = $status['exitcode'];
        proc_close($proc);
        fwrite(STDERR, "内置服务器退出（exit {$code}）\n");
        exit($code === 0 ? 0 : 1);
    }
    usleep(200000);
}
exit(0);
