# Andy Core — 网站结构管理模块

模块 ID：website_structure
版本：1.0.0
默认状态：关闭（Registry V2）

## 后台菜单

- 网站结构
  - 可视化结构
  - 页面树
  - 孤岛页面

三个页面均由 Andy Core 提供中文界面。模块关闭时不注册菜单、AJAX、管理页面或扫描运行入口；已有 WordPress 页面、分类、SKU、链接及扫描记录不删除。

## 架构边界

Andy Core 负责通用管理界面、权限与 nonce、菜单、AJAX 入口、默认 WordPress 内容提供器，以及页面树/思维导图/孤岛页面的交互。

网站专属的数据模型必须留在站点适配器中。适配器通过 andy_core_website_structure_provider filter 返回对象，至少实现 get_nodes()；可选实现：

- get_id()
- get_audit_payload( $nodes )
- create( $payload )
- assign( $payload )
- add_link( $payload )
- remove_link( $payload )
- scan( $payload )

默认 WordPress 提供器读取当前站点公开且可管理的文章类型，支持普通页面/文章草稿及结构父级关系。结构父级元数据使用 _andy_core_website_structure_parent_v1，不改变已发布 URL。

通用提供器没有全站渲染扫描器：已发布对象显示待核实，不把未知计为零内链或孤岛。不自动扫描，不发起 HTTP 请求，不创建扫描历史表。

默认提供器不直接改写正文添加/删除内链；未安装明确的站点写入适配器时会拒绝写入，避免破坏现有内容。

## YBY Irrigation 适配器

YBY 的产品分类、PIM、SKU、技术文档、视频、路由规则、真实内链块和现有孤岛扫描仍由 YBY MU-plugin 适配器提供。它们不进入 Andy Core，不将 YBY 数据或快照打包到通用插件。

旧的 YBY 菜单与旧 AJAX/Admin-Post 路由由 Core 入口替代；旧链接在模块启用时重定向至中文菜单。模块关闭时停止管理入口和扫描接口；已有公开页面、内链输出及站点自身的路由保护继续由站点适配器维护。

## 数据库与运行负担

- 不新增自定义数据库表。
- 模块开关使用既有 Registry V2 option；结构父级使用现有 postmeta，不建立新表。
- 页面树按需读取；不运行 30 秒自动轮询。
- 孤岛扫描只由管理员手动启动。
- 通用提供器不发起网络请求；站点专属 HTTP 检查仅由站点适配器按批次执行。

## 文件

- inc/class-yby-website-structure-module.php
- inc/class-yby-website-structure-wordpress-provider.php
- assets/website-structure/visual.html
- assets/website-structure/page-tree.html

## 测试

运行：

- php tests/website-structure-module-harness.php
- php tests/website-structure-module-harness.php (also validates packaged asset bindings)

Local 验收：26 项浏览器检查全部通过（中文三页、2346 节点、草稿与权限、10 节点上限、搜索及最大化；0 JS 异常）；后续真实启停 11 项检查通过（2353 节点、图谱/链接/审计哈希一致、其他模块不变、OFF/ON 首页 HTTP 200）。测试对象已清理。全站孤岛扫描完整性仍待站点适配器验收，不属于新 SEO 功能。


通用提供器另经 Local WP 真实测试 8 项通过：原生根和类型、草稿、父子、重复拦截、循环拦截、结构归类、原 URL 保留、未配置操作拒绝；两个临时草稿已清理。
