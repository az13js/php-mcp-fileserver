<?php
/**
 * MCP文件服务器 - MCP协议处理器
 *
 * 功能：实现MCP (Model Context Protocol) 协议
 * 协议版本：2024-11-05
 *
 * 核心方法：
 * - initialize: 初始化握手
 * - ping: 心跳检测
 * - tools/list: 列出工具
 * - tools/call: 调用工具
 */

declare(strict_types=1);

namespace MCPFileServer;

use RuntimeException;

class McpProtocolHandler
{
    private FileTools $fileTools;
    private Security $security;

    /** @var string MCP协议版本 */
    private const PROTOCOL_VERSION = '2024-11-05';

    /** @var bool 是否已完成初始化握手 */
    private bool $initialized = false;

    public function __construct(FileTools $fileTools, Security $security)
    {
        $this->fileTools = $fileTools;
        $this->security = $security;
    }

    /**
     * 处理JSON-RPC请求
     */
    public function handleRequest(string $jsonRequest): string
    {
        // 解析请求
        $request = json_decode($jsonRequest, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->createErrorResponse(
                null,
                -32700,
                'Parse error: 无效的JSON格式'
            );
        }

        // 验证请求结构
        if (!isset($request['jsonrpc']) || $request['jsonrpc'] !== '2.0') {
            return $this->createErrorResponse(
                $request['id'] ?? null,
                -32600,
                'Invalid Request: 不是有效的JSON-RPC 2.0请求'
            );
        }

        $id = $request['id'] ?? null;
        $method = $request['method'] ?? '';
        $params = $request['params'] ?? [];

        // 如果是通知（没有id），不返回响应
        if ($id === null) {
            $this->handleNotification($method, $params);
            return '';
        }

        // 执行方法
        try {
            $result = $this->executeMethod($method, $params);
            return $this->createSuccessResponse($id, $result);
        } catch (RuntimeException $e) {
            return $this->createErrorResponse($id, -32603, $e->getMessage());
        } catch (\Exception $e) {
            error_log("[MCP Handler] 未捕获的异常: " . $e->getMessage());
            return $this->createErrorResponse($id, -32603, 'Internal error');
        }
    }

    /**
     * 处理通知（无需响应的请求）
     */
    private function handleNotification(string $method, array $params): void
    {
        if ($method === 'notifications/initialized') {
            $this->initialized = true;
            error_log("[MCP] 客户端已确认初始化");
        }
    }

    /**
     * 执行RPC方法
     */
    private function executeMethod(string $method, array $params)
    {
        // 方法路由
        switch ($method) {
            case 'initialize':
                return $this->initialize($params);

            case 'ping':
                return $this->ping();

            case 'tools/list':
                return $this->listTools();

            case 'tools/call':
                return $this->callTool($params);

            case 'resources/list':
                return $this->listResources();

            case 'prompts/list':
                return $this->listPrompts();

            default:
                throw new RuntimeException("Method not found: {$method}");
        }
    }

    /**
     * MCP初始化握手
     *
     * 返回：
     * - protocolVersion: 协议版本
     * - capabilities: 服务器能力
     * - serverInfo: 服务器信息
     */
    private function initialize(array $params): array
    {
        $clientProtocolVersion = $params['protocolVersion'] ?? '';

        // 记录客户端信息
        error_log("[MCP] 初始化握手 - 客户端协议版本: {$clientProtocolVersion}");

        return [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'capabilities' => [
                'tools' => [
                    'listChanged' => false
                ],
                'resources' => [
                    'subscribe' => false,
                    'listChanged' => false
                ],
                'prompts' => [
                    'listChanged' => false
                ]
            ],
            'serverInfo' => [
                'name' => 'mcp-file-server',
                'version' => '1.0.0'
            ]
        ];
    }

    /**
     * 心跳检测
     */
    private function ping(): array
    {
        return [];
    }

    /**
     * 列出可用工具（MCP协议要求）
     */
    private function listTools(): array
    {
        return [
            'tools' => $this->fileTools->getToolDefinitions()
        ];
    }

    /**
     * 调用工具（MCP协议要求）
     *
     * 参数格式：
     * {
     *   "name": "tool_name",
     *   "arguments": { ... }
     * }
     */
    private function callTool(array $params): array
    {
        if (!isset($params['name'])) {
            throw new RuntimeException("缺少必需参数: name");
        }

        $toolName = $params['name'];
        $arguments = $params['arguments'] ?? [];

        // 执行工具调用
        $result = $this->fileTools->callTool($toolName, $arguments);

        // MCP协议要求返回content数组
        return [
            'content' => [
                [
                    'type' => 'text',
                    'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                ]
            ],
            'isError' => false
        ];
    }

    /**
     * 列出资源（MCP协议可选功能）
     */
    private function listResources(): array
    {
        // 文件服务器通过工具提供文件访问，不直接提供资源列表
        return [
            'resources' => []
        ];
    }

    /**
     * 列出提示模板（MCP协议可选功能）
     */
    private function listPrompts(): array
    {
        // 文件服务器不提供提示模板
        return [
            'prompts' => []
        ];
    }

    /**
     * 创建成功响应
     */
    private function createSuccessResponse($id, $result): string
    {
        return json_encode([
            'jsonrpc' => '2.0',
            'result' => $result,
            'id' => $id
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * 创建错误响应
     */
    private function createErrorResponse($id, int $code, string $message): string
    {
        return json_encode([
            'jsonrpc' => '2.0',
            'error' => [
                'code' => $code,
                'message' => $message
            ],
            'id' => $id
        ], JSON_UNESCAPED_UNICODE);
    }
}
