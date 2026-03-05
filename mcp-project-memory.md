# MCP文件服务器项目 - 完整记忆文档
## 一、项目背景与目标
### 1.1 初始需求
- **核心任务**：使用PHP 7.4实现一个无第三方依赖的文件管理MCP服务器
- **安全要求**：只允许通过环境变量配置操作指定目录下的文件，未配置则默认不限制
- **运行环境**：最初为CLI模式，后调整为PHP-FPM（Web服务模式）
### 1.2 最终交付成果
一个符合MCP协议规范的文件管理服务器，支持以下功能：
- 文件读写、目录列表、创建目录、删除文件/目录
- 通过环境变量控制访问权限
- 完整的安全防护机制（路径遍历攻击防护）
---
## 二、关键决策历程（思维演进）
### 决策1：为什么没有bin目录？
**背景**：
- 初次实现时，我基于CLI模式设计了工程结构，包含了`bin/server.php`作为入口
- 用户指出"罗列的工程里面没有bin目录"
**问题根源**：
- 我在第一个回复中的"目录结构示意图"里遗漏了`bin/`目录
- 但在后续内容中补充了`bin/server.php`的完整实现
**最终结论**：
- CLI版本需要`bin/`目录
- PHP-FPM版本改为`public/index.php`作为入口，不再需要`bin/`目录
---
### 决策2：MCP协议的深度验证
**第一次实现（错误）**：
- 自定义方法命名：`file/read`、`file/write`
- 缺少协议握手：没有`initialize`方法
- 无能力声明：未返回`capabilities`
- 错误思维：采用了"翻译式编程"，看到文件服务器就直接实现文件操作
**深度分析过程**（运用5Why追问法）：
```
第1层：为什么方法名错误？→ 使用了自定义命名而非MCP标准
第2层：为什么没有握手？→ 未理解MCP协议的会话机制
第3层：为什么无能力声明？→ 没有研究协议规范
第4层：为什么没研究？→ 过度依赖直觉，缺乏证据溯源
第5层：根本原因 → 采用了"翻译式实现"，而非"协议驱动开发"
```
**正确实现（修正后）**：
- 实现标准方法：`initialize`、`ping`、`tools/list`、`tools/call`
- 协议握手：返回`protocolVersion`、`capabilities`、`serverInfo`
- 工具调用规范：通过`tools/call`+工具名称的方式调用
- 响应格式：符合MCP的`content`数组结构
**核心教训**：
> 不要假设，要验证。协议实现必须严格遵循规范，而非"看起来合理"的自定义方案。
---
### 决策3：运行环境的迁移（CLI → PHP-FPM）
**迁移原因**：
用户提出"我要改为在php-fpm中执行"
**关键差异分析**：
| 维度 | CLI模式 | PHP-FPM模式 |
|------|---------|-------------|
| 通信方式 | STDIN/STDOUT | HTTP Request/Response |
| 输入获取 | `fgets(STDIN)` | `file_get_contents('php://input')` |
| 输出方式 | `echo` + `\n` | `echo` + HTTP Headers |
| 生命周期 | 长驻进程 | 请求-响应后销毁 |
| 安全风险 | 本地权限控制 | 网络暴露、远程攻击 |
| 环境变量 | 直接`getenv()` | 需通过`$_SERVER`或PHP-FPM配置传递 |
**核心改造点**：
1. **入口文件变更**：`bin/server.php` → `public/index.php`
2. **HTTP头部设置**：添加安全头部（X-Content-Type-Options、X-Frame-Options等）
3. **请求方法验证**：只允许POST请求
4. **环境变量适配**：兼容`$_SERVER`和`getenv()`两种方式
5. **错误响应标准化**：返回符合JSON-RPC 2.0的错误格式
---
### 决策4：移除config目录
**原因分析**：
- 在简化后的工程中，`config`目录没有实际用途
- 环境变量直接在代码中读取，无需额外配置文件
- 遵循**YAGNI原则**（You Aren't Gonna Need It）：不要保留当前不需要的代码
**最终工程结构**：
```
mcp-fileserver/
├── public/
│   └── index.php          # 唯一入口
├── src/
│   ├── Security.php       # 安全模块
│   ├── FileTools.php      # 业务逻辑
│   └── McpProtocolHandler.php # 协议处理
└── composer.json          # 自动加载配置
```
---
### 决策5：项目文档体系建设（2026年更新）
**背景**：
项目完成后，为了提升可用性和传播性，需要建立完整的文档体系。
**文档类型**：
1. **README.md**：项目使用手册，面向使用者
2. **技术博客**：开发经验分享，面向开发者社区
3. **mcp-project-memory.md**：项目记忆文档，记录决策历程
**编写经验总结**：
#### README.md 编写原则
- **结构化展示**：使用清晰的章节划分（安装、配置、使用、API）
- **代码示例驱动**：每个功能点都提供可直接使用的 curl 示例
- **安全重点突出**：单独设立安全机制章节，强调路径遍历防护
- **配置详细说明**：分别给出 PHP-FPM 和 Nginx 的配置示例
#### 技术博客写作心得
- **以故事线串联**：从"陷阱"到"觉醒"再到"最佳实践"的叙事结构
- **运用对比手法**：CLI vs PHP-FPM、错误实现 vs 正确实现的对比表格
- **抽象概念具体化**：用"USB接口哲学"类比MCP协议标准
- **代码片段精选**：只展示最核心的 `realpath()` 防御逻辑，而非完整代码
**核心理念**：
> 文档不是代码的附属品，而是项目可维护性的核心组成部分。好的文档能让读者在30秒内理解项目价值，5分钟内完成基础使用。
---
## 三、MCP协议核心要点
### 3.1 协议版本
- 当前版本：`2024-11-05`
- 基础协议：JSON-RPC 2.0
### 3.2 必须实现的方法
| 方法名 | 功能 | 关键返回字段 |
|--------|------|--------------|
| `initialize` | 握手初始化 | `protocolVersion`, `capabilities`, `serverInfo` |
| `ping` | 心跳检测 | 空对象 `{}` |
| `tools/list` | 列出工具 | `tools` 数组（含 `name`, `description`, `inputSchema`） |
| `tools/call` | 调用工具 | `content` 数组（含 `type: "text"`, `text` 字段） |
### 3.3 响应格式关键点
**工具调用结果必须包装在content数组中**：
```json
{
  "content": [
    {
      "type": "text",
      "text": "{\"result\": \"data\"}"
    }
  ],
  "isError": false
}
```
### 3.4 JSON-RPC 2.0 错误码
| 错误码 | 含义 | 使用场景 |
|--------|------|----------|
| -32700 | Parse error | JSON解析失败 |
| -32600 | Invalid Request | 非JSON-RPC 2.0请求 |
| -32601 | Method not found | 方法不存在 |
| -32602 | Invalid params | 参数无效 |
| -32603 | Internal error | 内部错误 |
---
## 四、安全设计核心
### 4.1 防护重点：路径遍历攻击
**攻击方式**：`../../../etc/passwd`
**防御逻辑**：
1. `realpath()` 解析所有符号链接和相对路径
2. 检查是否以允许目录开头
3. 防止部分匹配（如 `/var/www` 匹配到 `/var/www-data`）
**核心代码模式**：
```php
// 关键防御：使用realpath()撕掉所有伪装
$realPath = realpath($userPath);
// 白名单检查：只检查真实路径
if (strpos($realPath, $allowedDir) === 0) {
    // 安全放行
}
```
### 4.2 环境变量配置
**PHP-FPM方式（推荐）**：
```ini
; /etc/php/7.4/fpm/pool.d/www.conf
env[MCP_ALLOWED_DIRS] = /var/www/data:/tmp/uploads
```
**Nginx方式**：
```nginx
fastcgi_param MCP_ALLOWED_DIRS /var/www/data:/tmp/uploads;
```
---
## 五、测试命令
```bash
# 初始化
curl -X POST http://localhost/index.php -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2024-11-05","capabilities":{}}}'
# 列出工具
curl -X POST http://localhost/index.php -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}'
# 读取文件
curl -X POST http://localhost/index.php -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"read_file","arguments":{"path":"/tmp/test.txt"}}}'
# 写入文件
curl -X POST http://localhost/index.php -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":4,"method":"tools/call","params":{"name":"write_file","arguments":{"path":"/tmp/test.txt","content":"Hello MCP"}}}'
# 列出目录
curl -X POST http://localhost/index.php -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":5,"method":"tools/call","params":{"name":"list_directory","arguments":{"path":"/tmp"}}}'
```
---
## 六、关键教训
### 6.1 技术层面
1. **不要假设，要验证**：协议实现必须严格遵循规范
2. **YAGNI原则**：移除了未使用的config目录
3. **防御性编程**：所有输入都验证，所有路径都规范化
4. **原生代码的价值**：脱离框架依赖，能更深刻理解底层原理
### 6.2 工程层面
1. **环境迁移需全面评估**：CLI → PHP-FPM 不仅仅是入口变更，更是生命周期和安全模型的转变
2. **文档是项目的一部分**：好的文档能降低90%的沟通成本
3. **记忆文档的重要性**：记录决策过程比记录结果更有价值
### 6.3 思维层面
1. **翻译式编程的危害**：看到需求直接转代码，容易忽略本质问题
2. **类比思维的力量**：用"USB接口"类比MCP协议，瞬间理解标准化的意义
3. **深度思考的价值**：用5Why追问法挖掘问题根源
---
## 七、项目元信息
- **开发语言**：PHP 7.4
- **第三方依赖**：无
- **协议版本**：MCP 2024-11-05
- **运行环境**：PHP-FPM
- **代码风格**：PSR-12
- **类型安全**：strict_types=1
---
## 八、未来展望
### 8.1 功能增强
- [ ] 支持文件搜索（基于文件名模糊匹配）
- [ ] 支持文件内容搜索（基于关键词）
- [ ] 支持文件压缩/解压
- [ ] 支持文件权限修改
- [ ] 支持符号链接创建
### 8.2 安全增强
- [ ] 添加请求频率限制
- [ ] 添加IP白名单
- [ ] 添加操作审计日志
- [ ] 支持文件类型过滤
### 8.3 协议增强
- [ ] 支持 MCP Resources 功能（文件系统作为资源暴露）
- [ ] 支持 MCP Prompts 功能（预定义文件操作模板）
- [ ] 支持服务器发送通知（文件变更通知）
---
## 九、附录
### 9.1 项目文件清单
| 文件路径 | 功能描述 | 代码行数 |
|---------|---------|---------|
| `public/index.php` | HTTP入口，请求预处理 | ~50行 |
| `src/Security.php` | 安全控制，路径验证 | ~80行 |
| `src/FileTools.php` | 文件操作业务逻辑 | ~200行 |
| `src/McpProtocolHandler.php` | MCP协议解析与分发 | ~120行 |
| `composer.json` | 依赖管理与自动加载 | ~15行 |
### 9.2 依赖关系图
```
public/index.php
    │
    ├── MCPFileServer\Security
    │       └── 环境变量读取
    │       └── 路径规范化
    │       └── 权限检查
    │
    ├── MCPFileServer\FileTools
    │       └── 依赖 Security
    │       └── 文件读写操作
    │
    └── MCPFileServer\McpProtocolHandler
            ├── 依赖 FileTools
            ├── 依赖 Security
            └── JSON-RPC 处理
```
---
**文档生成时间**：2025年3月
**最后更新时间**：2025年3月
**文档版本**：v1.1
---
> **注**：该记忆内容是AI产生的，里面的内容不一定正确，仅用于回忆之前发生的事情。但它记录了从"翻译式编程"到"协议驱动开发"的思维跃迁，这份思维历程是项目最宝贵的财富。
