<?php
/**
 * MCP文件服务器 - Web入口
 *
 * 协议：HTTP + JSON-RPC 2.0
 * 方法：POST
 * Content-Type: application/json
 *
 * 使用方法：
 * curl -X POST http://localhost/index.php \
 *   -H "Content-Type: application/json" \
 *   -d '{"jsonrpc":"2.0","method":"initialize","id":1,"params":{...}}'
 */

declare(strict_types=1);

// 错误处理配置
error_reporting(E_ALL);
ini_set('display_errors', '0'); // 生产环境关闭错误输出
ini_set('log_errors', '1');

// 加载自动加载器
require_once __DIR__ . '/../vendor/autoload.php';

use MCPFileServer\Security;
use MCPFileServer\FileTools;
use MCPFileServer\McpProtocolHandler;

try {
    // 设置响应头
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

    // CORS支持（如果需要跨域访问，请根据实际情况配置）
    // header('Access-Control-Allow-Origin: *');
    // header('Access-Control-Allow-Methods: POST');
    // header('Access-Control-Allow-Headers: Content-Type');

    // 预检请求处理
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    // 强制只允许POST请求
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'jsonrpc' => '2.0',
            'error' => [
                'code' => -32600,
                'message' => 'Method Not Allowed: 只允许POST请求'
            ],
            'id' => null
        ]);
        exit;
    }

    // 读取HTTP请求体
    $requestBody = file_get_contents('php://input');

    if (empty($requestBody)) {
        http_response_code(400);
        echo json_encode([
            'jsonrpc' => '2.0',
            'error' => [
                'code' => -32700,
                'message' => 'Parse error: 请求体为空'
            ],
            'id' => null
        ]);
        exit;
    }

    // 初始化核心组件
    // 注意：在PHP-FPM中，每个请求都会重新实例化
    $security = new Security();
    $fileTools = new FileTools($security);
    $handler = new McpProtocolHandler($fileTools, $security);

    // 记录调试信息（输出到PHP错误日志）
    error_log("[MCP Web] 收到请求: " . substr($requestBody, 0, 200) . "...");

    // 处理MCP请求
    $response = $handler->handleRequest($requestBody);

    // 返回响应
    if ($response !== '') {
        echo $response;
    } else {
        // 对于通知消息，返回204 No Content
        http_response_code(204);
    }

} catch (\InvalidArgumentException $e) {
    // 配置错误
    http_response_code(500);
    error_log("[MCP Web 配置错误] " . $e->getMessage());
    echo json_encode([
        'jsonrpc' => '2.0',
        'error' => [
            'code' => -32603,
            'message' => 'Server configuration error'
        ],
        'id' => null
    ]);

} catch (\Exception $e) {
    // 运行时错误
    http_response_code(500);
    error_log("[MCP Web 运行错误] " . $e->getMessage());
    echo json_encode([
        'jsonrpc' => '2.0',
        'error' => [
            'code' => -32603,
            'message' => 'Internal error'
        ],
        'id' => null
    ]);
}
