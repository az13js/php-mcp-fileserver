<?php
/**
 * MCP文件服务器 - 文件操作工具集
 *
 * 功能：定义MCP工具，实现文件操作
 * 设计原则：符合MCP协议规范
 */

declare(strict_types=1);

namespace MCPFileServer;

use RuntimeException;

class FileTools
{
    private Security $security;

    /** @var int 最大文件大小限制（10MB） */
    private const MAX_FILE_SIZE = 10485760;

    public function __construct(Security $security)
    {
        $this->security = $security;
    }

    /**
     * 返回工具列表（符合MCP协议的tools/list响应）
     *
     * 每个工具必须包含：
     * - name: 工具名称
     * - description: 工具描述
     * - inputSchema: 参数JSON Schema
     */
    public function getToolDefinitions(): array
    {
        return [
            [
                'name' => 'read_file',
                'description' => '读取文件内容',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => [
                            'type' => 'string',
                            'description' => '文件路径'
                        ]
                    ],
                    'required' => ['path']
                ]
            ],
            [
                'name' => 'write_file',
                'description' => '写入文件内容',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => [
                            'type' => 'string',
                            'description' => '文件路径'
                        ],
                        'content' => [
                            'type' => 'string',
                            'description' => '文件内容'
                        ]
                    ],
                    'required' => ['path', 'content']
                ]
            ],
            [
                'name' => 'list_directory',
                'description' => '列出目录内容',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => [
                            'type' => 'string',
                            'description' => '目录路径'
                        ]
                    ],
                    'required' => ['path']
                ]
            ],
            [
                'name' => 'delete_file',
                'description' => '删除文件或目录',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => [
                            'type' => 'string',
                            'description' => '文件或目录路径'
                        ]
                    ],
                    'required' => ['path']
                ]
            ],
            [
                'name' => 'create_directory',
                'description' => '创建目录',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => [
                            'type' => 'string',
                            'description' => '目录路径'
                        ]
                    ],
                    'required' => ['path']
                ]
            ],
            [
                'name' => 'get_file_info',
                'description' => '获取文件或目录信息',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => [
                            'type' => 'string',
                            'description' => '文件或目录路径'
                        ]
                    ],
                    'required' => ['path']
                ]
            ]
        ];
    }

    /**
     * 调用工具（符合MCP协议的tools/call处理）
     *
     * @param string $toolName 工具名称
     * @param array $arguments 参数
     * @return array 工具执行结果
     */
    public function callTool(string $toolName, array $arguments): array
    {
        switch ($toolName) {
            case 'read_file':
                return $this->readFile($arguments['path']);

            case 'write_file':
                return $this->writeFile($arguments['path'], $arguments['content']);

            case 'list_directory':
                return $this->listDirectory($arguments['path']);

            case 'delete_file':
                return $this->deleteFile($arguments['path']);

            case 'create_directory':
                return $this->createDirectory($arguments['path']);

            case 'get_file_info':
                return $this->getFileInfo($arguments['path']);

            default:
                throw new RuntimeException("未知工具: {$toolName}");
        }
    }

    private function readFile(string $path): array
    {
        $path = $this->security->normalizePath($path);

        if (!$this->security->isPathAllowed($path)) {
            throw new RuntimeException("访问被拒绝：路径不在允许范围内");
        }

        if (!file_exists($path)) {
            throw new RuntimeException("文件不存在: {$path}");
        }

        if (!is_readable($path)) {
            throw new RuntimeException("文件不可读: {$path}");
        }

        $fileSize = filesize($path);
        if ($fileSize > self::MAX_FILE_SIZE) {
            throw new RuntimeException(
                "文件过大（最大" . (self::MAX_FILE_SIZE / 1048576) . "MB）"
            );
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException("读取文件失败: {$path}");
        }

        return [
            'content' => $content,
            'size' => strlen($content),
            'mimeType' => 'text/plain'
        ];
    }

    private function writeFile(string $path, string $content): array
    {
        $path = $this->security->normalizePath($path);

        if (!$this->security->isPathAllowed($path)) {
            throw new RuntimeException("访问被拒绝：路径不在允许范围内");
        }

        if (strlen($content) > self::MAX_FILE_SIZE) {
            throw new RuntimeException(
                "内容过大（最大" . (self::MAX_FILE_SIZE / 1048576) . "MB）"
            );
        }

        $result = file_put_contents($path, $content, LOCK_EX);
        if ($result === false) {
            throw new RuntimeException("写入文件失败: {$path}");
        }

        return [
            'success' => true,
            'bytesWritten' => $result
        ];
    }

    private function listDirectory(string $path): array
    {
        $path = $this->security->normalizePath($path);

        if (!$this->security->isPathAllowed($path)) {
            throw new RuntimeException("访问被拒绝：路径不在允许范围内");
        }

        if (!is_dir($path)) {
            throw new RuntimeException("路径不是目录: {$path}");
        }

        $items = scandir($path);
        if ($items === false) {
            throw new RuntimeException("读取目录失败: {$path}");
        }

        $result = [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;

            $fullPath = $path . '/' . $item;
            $result[] = [
                'name' => $item,
                'path' => $fullPath,
                'type' => is_dir($fullPath) ? 'directory' : 'file',
                'size' => is_file($fullPath) ? filesize($fullPath) : null,
                'modified' => filemtime($fullPath)
            ];
        }

        return [
            'path' => $path,
            'items' => $result,
            'count' => count($result)
        ];
    }

    private function deleteFile(string $path): array
    {
        $path = $this->security->normalizePath($path);

        if (!$this->security->isPathAllowed($path)) {
            throw new RuntimeException("访问被拒绝：路径不在允许范围内");
        }

        if (!file_exists($path)) {
            throw new RuntimeException("文件或目录不存在: {$path}");
        }

        if (is_dir($path)) {
            $this->deleteDirectoryRecursive($path);
        } else {
            if (!unlink($path)) {
                throw new RuntimeException("删除文件失败: {$path}");
            }
        }

        return ['success' => true];
    }

    private function createDirectory(string $path): array
    {
        $path = $this->security->normalizePath($path);

        if (!$this->security->isPathAllowed($path)) {
            throw new RuntimeException("访问被拒绝：路径不在允许范围内");
        }

        if (file_exists($path)) {
            throw new RuntimeException("路径已存在: {$path}");
        }

        if (!mkdir($path, 0755, true)) {
            throw new RuntimeException("创建目录失败: {$path}");
        }

        return ['success' => true];
    }

    private function getFileInfo(string $path): array
    {
        $path = $this->security->normalizePath($path);

        if (!$this->security->isPathAllowed($path)) {
            throw new RuntimeException("访问被拒绝：路径不在允许范围内");
        }

        if (!file_exists($path)) {
            throw new RuntimeException("文件或目录不存在: {$path}");
        }

        return [
            'path' => $path,
            'type' => is_dir($path) ? 'directory' : 'file',
            'size' => is_file($path) ? filesize($path) : null,
            'modified' => filemtime($path),
            'readable' => is_readable($path),
            'writable' => is_writable($path)
        ];
    }

    private function deleteDirectoryRecursive(string $path): void
    {
        $items = scandir($path);
        if ($items === false) {
            throw new RuntimeException("读取目录失败: {$path}");
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;

            $fullPath = $path . '/' . $item;

            if (is_dir($fullPath)) {
                $this->deleteDirectoryRecursive($fullPath);
            } else {
                if (!unlink($fullPath)) {
                    throw new RuntimeException("删除文件失败: {$fullPath}");
                }
            }
        }

        if (!rmdir($path)) {
            throw new RuntimeException("删除目录失败: {$path}");
        }
    }
}
