<?php
/**
 * MCP文件服务器 - 安全验证模块
 *
 * 适配 PHP-FPM 环境
 */

declare(strict_types=1);

namespace MCPFileServer;

use InvalidArgumentException;

class Security
{
    private array $allowedDirs;
    private bool $restrictEnabled;

    public function __construct()
    {
        // PHP-FPM中环境变量的获取方式
        // 优先从 $_SERVER 获取，因为getenv在某些配置下可能不工作
        $envValue = $_SERVER['MCP_ALLOWED_DIRS'] ?? getenv('MCP_ALLOWED_DIRS');

        if ($envValue === false || $envValue === '' || $envValue === null) {
            $this->restrictEnabled = false;
            $this->allowedDirs = [];
        } else {
            $this->restrictEnabled = true;
            $this->allowedDirs = $this->parseAllowedDirs($envValue);
        }
    }

    private function parseAllowedDirs(string $envValue): array
    {
        $dirs = explode(':', $envValue);
        $validDirs = [];

        foreach ($dirs as $dir) {
            $dir = trim($dir);
            if ($dir === '') continue;

            $realPath = realpath($dir);

            if ($realPath === false || !is_dir($realPath)) {
                error_log("[MCP Security] 警告：配置的目录无效: {$dir}");
                continue;
            }

            $validDirs[] = $realPath;
        }

        if (empty($validDirs)) {
            throw new InvalidArgumentException(
                'MCP_ALLOWED_DIRS已设置，但所有配置的目录都无效。'
            );
        }

        return $validDirs;
    }

    public function isPathAllowed(string $path): bool
    {
        if (!$this->restrictEnabled) {
            return true;
        }

        $realPath = realpath($path);

        if ($realPath === false) {
            $parentDir = dirname($path);
            $realParentPath = realpath($parentDir);

            if ($realParentPath === false) {
                return false;
            }

            return $this->isInAllowedDirs($realParentPath);
        }

        return $this->isInAllowedDirs($realPath);
    }

    private function isInAllowedDirs(string $realPath): bool
    {
        foreach ($this->allowedDirs as $allowedDir) {
            if (strpos($realPath, $allowedDir) === 0) {
                $nextChar = substr($realPath, strlen($allowedDir), 1);
                if ($nextChar === '/' || $nextChar === false) {
                    return true;
                }
            }
        }

        return false;
    }

    public function normalizePath(string $path): string
    {
        $path = preg_replace('#/+#', '/', $path);
        if ($path !== '/' && substr($path, -1) === '/') {
            $path = substr($path, 0, -1);
        }
        return $path;
    }

    public function getAllowedDirs(): array
    {
        return $this->allowedDirs;
    }

    public function isRestrictionEnabled(): bool
    {
        return $this->restrictEnabled;
    }
}
