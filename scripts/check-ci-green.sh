#!/usr/bin/env bash
# 发布前置验绿：校验指定 commit 的普通 CI（ci.yml）最新一次运行已 completed 且 success
#
# 用法：bash scripts/check-ci-green.sh <workflow_runs.json>
#   <workflow_runs.json> 为 GET /repos/{owner}/{repo}/actions/workflows/ci.yml/runs?head_sha=<sha>&per_page=10
#   的 API 响应 JSON（取列表首条即最新一次运行，重跑成功即视为通过）。
# 退出码：0 = 普通 CI 全绿，允许发布；1 = 进行中 / 未通过 / 无记录 / 响应异常。
set -euo pipefail

JSON_FILE="${1:-}"
if [ -z "$JSON_FILE" ] || [ ! -f "$JSON_FILE" ]; then
    echo "✗ 用法：bash scripts/check-ci-green.sh <workflow_runs.json>" >&2
    exit 1
fi

php -r '
$file = $argv[1];
$raw = @file_get_contents($file);
$data = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($data) || !isset($data["workflow_runs"]) || !is_array($data["workflow_runs"])) {
    fwrite(STDERR, "✗ 无法解析普通 CI 运行记录（API 响应异常）\n");
    exit(1);
}
$valid = array();
foreach ($data["workflow_runs"] as $r) {
    // 跳过被并发组取消的 run（取消非代码失败），取最近一条有效终态/进行中 run
    if (isset($r["conclusion"]) && $r["conclusion"] === "cancelled") {
        continue;
    }
    $valid[] = $r;
}
if (count($valid) === 0) {
    fwrite(STDERR, "✗ 该 commit 无有效普通 CI 运行记录，请先在该 commit 所属分支跑通 CI 再发版\n");
    exit(1);
}
$run = $valid[0];
$status = isset($run["status"]) ? (string)$run["status"] : "";
$conc = isset($run["conclusion"]) ? (string)$run["conclusion"] : "";
$id = isset($run["id"]) ? (string)$run["id"] : "?";
if ($status !== "completed") {
    fwrite(STDERR, "✗ 普通 CI（run #{$id}）尚未完成（当前状态: {$status}），请等待全绿后再发版\n");
    exit(1);
}
if ($conc !== "success") {
    fwrite(STDERR, "✗ 普通 CI（run #{$id}）未通过（结论: {$conc}），禁止发布\n");
    exit(1);
}
echo "✓ 普通 CI（run #{$id}）已完成且全绿，允许发布\n";
exit(0);
' "$JSON_FILE"
