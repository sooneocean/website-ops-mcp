<?php

/**
 * STDIO MCP Server Round-trip Smoke Test
 * Usage: php bin/test-stdio-roundtrip.php
 *
 * Spawns mcp/stdio-server.php as a child process via proc_open, sends three
 * JSON-RPC requests over STDIN, asserts the responses, and exits.
 *
 * Purpose: covers the gap left by test-acceptance-criteria.php criterion 1,
 * which only does an in-process count check and never exercises the real
 * STDIO server loop. R7 in the plan requires a real round-trip.
 *
 * Windows notes:
 *   - proc_open pipes are bidirectional; child STDERR goes to a temp file to
 *     avoid deadlock if the child emits INFO/DEBUG lines that fill the pipe.
 *   - stream_set_blocking on STDOUT pipe is enabled for deterministic reads.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$stderrLog = tempnam(sys_get_temp_dir(), 'stdio-stderr-');
$descriptors = [
    0 => ['pipe', 'r'],          // child stdin
    1 => ['pipe', 'w'],          // child stdout
    2 => ['file', $stderrLog, 'w'], // child stderr → file (avoid deadlock)
];

$phpBinary = PHP_BINARY;
$script = escapeshellarg($rootDir . '/mcp/stdio-server.php');
$command = "$phpBinary $script";

echo "=== STDIO Round-trip Smoke Test ===\n";
echo "Child command: $command\n";
echo "Child stderr log: $stderrLog\n\n";

$process = proc_open($command, $descriptors, $pipes);

if (!is_resource($process)) {
    fwrite(STDERR, "[FATAL] Failed to spawn child process\n");
    exit(1);
}

stream_set_blocking($pipes[1], true);

$pass = 0;
$fail = 0;

$requests = [
    [
        'name'     => 'initialize',
        'payload'  => ['jsonrpc' => '2.0', 'method' => 'initialize', 'params' => [], 'id' => 1],
        'expected' => 'result.protocolVersion string present',
        'assert'   => function (array $r): ?string {
            if (!isset($r['result']['protocolVersion']) || !is_string($r['result']['protocolVersion'])) {
                return 'missing result.protocolVersion string';
            }
            return null;
        },
    ],
    [
        'name'     => 'tools/list',
        'payload'  => ['jsonrpc' => '2.0', 'method' => 'tools/list', 'params' => [], 'id' => 2],
        'expected' => 'result.tools array length == 10',
        'assert'   => function (array $r): ?string {
            $tools = $r['result']['tools'] ?? null;
            if (!is_array($tools)) {
                return 'result.tools not an array';
            }
            if (count($tools) !== 10) {
                return 'expected 10 tools, got ' . count($tools);
            }
            return null;
        },
    ],
    [
        'name'     => 'resources/list',
        'payload'  => ['jsonrpc' => '2.0', 'method' => 'resources/list', 'params' => [], 'id' => 3],
        'expected' => 'result.resources array length == 5',
        'assert'   => function (array $r): ?string {
            $resources = $r['result']['resources'] ?? null;
            if (!is_array($resources)) {
                return 'result.resources not an array';
            }
            if (count($resources) !== 5) {
                return 'expected 5 resources, got ' . count($resources);
            }
            return null;
        },
    ],
];

foreach ($requests as $i => $req) {
    $num = $i + 1;
    echo "[Request $num] {$req['name']}\n";
    echo "  Expected: {$req['expected']}\n";

    $json = json_encode($req['payload'], JSON_UNESCAPED_SLASHES);
    fwrite($pipes[0], $json . "\n");
    fflush($pipes[0]);

    $line = fgets($pipes[1]);
    if ($line === false) {
        echo "  Actual: (no response, child closed STDOUT)\n";
        echo "  ✗ FAIL\n\n";
        $fail++;
        continue;
    }

    $line = trim($line);
    $response = json_decode($line, true);
    if (!is_array($response)) {
        echo "  Actual: non-JSON response: " . substr($line, 0, 200) . "\n";
        echo "  ✗ FAIL\n\n";
        $fail++;
        continue;
    }

    $actualSummary = summarize_response($response);
    echo "  Actual: $actualSummary\n";

    $error = $req['assert']($response);
    if ($error === null) {
        echo "  ✓ PASS\n\n";
        $pass++;
    } else {
        echo "  ✗ FAIL: $error\n\n";
        $fail++;
    }
}

// Close stdin so the child loop exits on EOF.
fclose($pipes[0]);
fclose($pipes[1]);

$exitCode = proc_close($process);

echo "Child exit code: $exitCode\n";
echo "Child stderr (first 40 lines):\n";
$stderrLines = @file($stderrLog) ?: [];
foreach (array_slice($stderrLines, 0, 40) as $line) {
    echo "  " . rtrim($line) . "\n";
}
@unlink($stderrLog);

echo "\n=== Summary ===\n";
echo "Passed: $pass / " . ($pass + $fail) . "\n";

if ($fail > 0) {
    echo "✗ STDIO round-trip had failures.\n";
    exit(1);
}

echo "✓ STDIO round-trip OK.\n";
exit(0);

function summarize_response(array $r): string {
    if (isset($r['error'])) {
        $code = $r['error']['code'] ?? '?';
        $msg = $r['error']['message'] ?? '?';
        return "error code=$code msg=$msg";
    }
    if (!isset($r['result'])) {
        return 'no result key';
    }

    $result = $r['result'];
    $parts = [];
    if (isset($result['protocolVersion'])) {
        $parts[] = "protocolVersion={$result['protocolVersion']}";
    }
    if (isset($result['tools']) && is_array($result['tools'])) {
        $parts[] = 'tools=' . count($result['tools']);
    }
    if (isset($result['resources']) && is_array($result['resources'])) {
        $parts[] = 'resources=' . count($result['resources']);
    }
    if (isset($result['prompts']) && is_array($result['prompts'])) {
        $parts[] = 'prompts=' . count($result['prompts']);
    }
    return implode(' ', $parts) ?: 'result present';
}
