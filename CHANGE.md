## 20261130

* 新增：JSON-LD 结构化数据（文章、页面、面包屑、站点、作者）
* 新增：首页和归档页 Canonical
* 新增：404 页面 noindex
* 新增：文章和页面增加 `<time>` 时间标记与作者署名
* 优化：语言标记统一为 zh-CN
* 优化：移除重复的 CSS 请求（dist/styles.css 加载两次、style.css 单独请求）
* 优化：前台移除 WordPress 区块样式（wp-block-library、classic-theme-styles）
* 优化：代码高亮（highlight.js / Monokai）仅在文章和页面加载
* 优化：Font Awesome 改为按需子集（约 400KB → 约 10KB），新增图标需运行 `npm run icons`

## 20260622

* 修复：主题缩略图显示不正确
* 优化：评论页面样式
* 新增：自定义编辑器按钮
* 优化：文章内容的H2-H3标题样式优化
* 修复：英文内容过长时溢出问题

## 20260621

* 修复文章页面代码款复制按钮畸形问题
* 优化底部工具栏间隙
* 修复友情链接被错误的添加nofollow属性问题
* 尝试修复平板电脑菜单换行问题
* 新增：UA屏蔽功能