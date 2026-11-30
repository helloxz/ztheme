<?php
/**
 * ztheme core.php
 * Core functions inherited from msimple
 */

// Check user login status
function ztheme_check_status() {
    if (is_user_logged_in()) {
        show_admin_bar(true);
    }
}
add_action('ztheme_status', 'ztheme_check_status');

/**
 * 把白名单条目归一化为裸 host
 * 支持：example.com、www.example.com、https://example.com/path、//example.com、*.example.com
 */
function ztheme_normalize_domain($entry) {
    $entry = trim((string) $entry);
    if ($entry === '') {
        return '';
    }
    
    // 去掉协议和协议相对前缀
    $entry = preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', $entry);
    $entry = preg_replace('#^//#', '', $entry);
    
    // 显式通配符
    $wildcard = false;
    if (strpos($entry, '*.') === 0) {
        $wildcard = true;
        $entry = substr($entry, 2);
    }
    
    // 只保留 host
    $host = wp_parse_url('http://' . $entry, PHP_URL_HOST);
    if (!$host) {
        $host = $entry;
    }
    
    $host = strtolower(trim($host));
    $host = rtrim($host, '.');
    if (strpos($host, 'www.') === 0) {
        $host = substr($host, 4);
    }
    
    if ($host === '') {
        return '';
    }
    
    return ($wildcard ? '*.' : '') . $host;
}

/**
 * 读取并解析 nofollow 白名单（结果在单次请求内缓存）
 */
function ztheme_nofollow_whitelist() {
    static $whitelist = null;
    if ($whitelist !== null) {
        return $whitelist;
    }
    
    $whitelist = array('exact' => array(), 'wildcard' => array());
    
    $raw = of_get_option('nofollow_whitelist');
    if (empty($raw)) {
        return $whitelist;
    }
    
    $lines = preg_split('/\r\n|\r|\n/', $raw);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        
        $domain = ztheme_normalize_domain($line);
        if ($domain === '') {
            continue;
        }
        
        if (strpos($domain, '*.') === 0) {
            $whitelist['wildcard'][] = substr($domain, 2);
        } else {
            $whitelist['exact'][$domain] = true;
        }
    }
    
    return $whitelist;
}

/**
 * 从链接中取出归一化的 host，非 http(s) 链接返回空字符串
 */
function ztheme_get_url_host($url) {
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    
    // 锚点、邮件、电话、脚本等不参与外链判断
    if ($url[0] === '#' || preg_match('#^(mailto|tel|javascript|data|ftp):#i', $url)) {
        return '';
    }
    
    // 带协议但不是 http(s) 的链接不处理
    if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url) && !preg_match('#^https?://#i', $url)) {
        return '';
    }
    
    // 无协议的 example.com/path 补成 //example.com/path 再解析
    $probe = $url;
    if (!preg_match('#^https?://#i', $probe) && strpos($probe, '//') !== 0) {
        $probe = '//' . $probe;
    }
    
    $host = wp_parse_url($probe, PHP_URL_HOST);
    if (!$host) {
        return '';
    }
    
    $host = strtolower(rtrim($host, '.'));
    if (strpos($host, 'www.') === 0) {
        $host = substr($host, 4);
    }
    
    return $host;
}

/**
 * 是否为站内链接（相对路径、锚点、同 host）
 */
function ztheme_url_is_internal($url) {
    $url = trim((string) $url);
    if ($url === '' || $url[0] === '#') {
        return true;
    }
    
    $host = ztheme_get_url_host($url);
    if ($host === '') {
        // 非 http(s) 协议或相对链接，按站内处理（不添加 nofollow）
        return true;
    }
    
    $home_host = ztheme_get_url_host(home_url('/'));
    
    return $host === $home_host;
}

/**
 * 是否命中 nofollow 白名单
 */
function ztheme_url_in_nofollow_whitelist($url) {
    $host = ztheme_get_url_host($url);
    if ($host === '') {
        return false;
    }
    
    $whitelist = ztheme_nofollow_whitelist();
    
    if (isset($whitelist['exact'][$host])) {
        return true;
    }
    
    foreach ($whitelist['wildcard'] as $domain) {
        if ($host === $domain) {
            return true;
        }
        $suffix = '.' . $domain;
        if (strlen($host) > strlen($suffix) && substr($host, -strlen($suffix)) === $suffix) {
            return true;
        }
    }
    
    return false;
}

/**
 * 给 <a> 标签追加 rel，已存在的 rel 做合并，不产生重复属性
 */
function ztheme_add_link_rel($tag, $rel) {
    if (preg_match('/\srel\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $matches)) {
        $existing = isset($matches[2]) && $matches[2] !== '' ? $matches[2] : (isset($matches[3]) ? $matches[3] : '');
        $tokens = array_filter(preg_split('/\s+/', strtolower(trim($existing))));
        
        foreach (explode(' ', $rel) as $token) {
            if (!in_array($token, $tokens, true)) {
                $tokens[] = $token;
            }
        }
        
        $merged = implode(' ', $tokens);
        if ($merged === strtolower(trim($existing))) {
            return $tag;
        }
        
        return preg_replace(
            '/\srel\s*=\s*("([^"]*)"|\'([^\']*)\')/i',
            ' rel="' . esc_attr($merged) . '"',
            $tag,
            1
        );
    }
    
    return ztheme_insert_link_attr($tag, 'rel="' . esc_attr($rel) . '"');
}

/**
 * 给 <a> 标签追加 target="_blank"（已有 target 则跳过）
 */
function ztheme_add_link_target($tag) {
    if (preg_match('/\starget\s*=/i', $tag)) {
        return $tag;
    }
    
    return ztheme_insert_link_attr($tag, 'target="_blank"');
}

/**
 * 在标签结束符前插入属性
 */
function ztheme_insert_link_attr($tag, $attr) {
    if (substr($tag, -2) === '/>') {
        return rtrim(substr($tag, 0, -2)) . ' ' . $attr . ' />';
    }
    
    if (substr($tag, -1) === '>') {
        return rtrim(substr($tag, 0, -1)) . ' ' . $attr . '>';
    }
    
    return $tag;
}

/**
 * 处理正文外链：站内链接不动，白名单只补 target，其余补 external nofollow + target
 */
function ztheme_nofollow_links($content) {
    return preg_replace_callback('/<a\b[^>]*>/i', function ($matches) {
        $tag = $matches[0];
        
        if (!preg_match('/\shref\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $href_match)) {
            return $tag;
        }
        
        $href = isset($href_match[2]) && $href_match[2] !== '' ? $href_match[2] : (isset($href_match[3]) ? $href_match[3] : '');
        $href = trim(html_entity_decode($href, ENT_QUOTES, 'UTF-8'));
        
        if ($href === '') {
            return $tag;
        }
        
        if (ztheme_url_is_internal($href)) {
            return $tag;
        }
        
        if (ztheme_url_in_nofollow_whitelist($href)) {
            return ztheme_add_link_target($tag);
        }
        
        $tag = ztheme_add_link_rel($tag, 'external nofollow');
        
        return ztheme_add_link_target($tag);
    }, $content);
}

// Markdown parsing
function ztheme_parsedown() {
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return get_the_content();
    }
    
    include_once(get_stylesheet_directory() . "/extend/Parsedown.php");
    $Parsedown = new Parsedown();
    
    $content = get_the_content();
    
    // Replace newlines in blockquotes
    $content = str_replace("a>\r\n", "a><br />", $content);
    $content = str_replace("a>\n", "a><br />", $content);
    
    // CDN image replacement
    if (!empty(of_get_option('cdn'))) {
        $siteurl = get_bloginfo('siteurl');
        $siteurl = str_replace('http://', '', $siteurl);
        $siteurl = str_replace('https://', '', $siteurl);
        $siteurl = rtrim($siteurl, '/');
        $content = str_replace("{$siteurl}/wp-content/uploads/", of_get_option('cdn') . "/wp-content/uploads/", $content);
    }
    
    $content = $Parsedown->text($content);
    $content = str_replace(">\n", ">", $content);
    
    // Replace table with styled class
    $content = str_replace('<table>', '<table class="w-full text-sm text-left text-slate-500 dark:text-slate-400">', $content);
    
    if (is_single() || is_page()) {
        $content = ztheme_nofollow_links($content);
        $content = str_replace('<img ', '<img loading="lazy" ', $content);
        echo $content;
    } else {
        $content = strip_tags($content);
        $content = mb_substr($content, 0, 150, 'UTF-8');
        echo $content;
    }
}
add_action('the_content', 'ztheme_parsedown');

// Pagination
function ztheme_pagenavi($range = 4) {
    global $paged, $wp_query;
    $max_page = $wp_query->max_num_pages;
    if ($max_page > 1) {
        if (!$paged) {
            $paged = 1;
        }
        
        // First page: show "查看更多" button only
        if ($paged == 1) {
            echo '<div class="flex justify-center"><a href="' . get_pagenum_link(2) . '" class="btn-primary px-6 py-2.5 rounded-lg">查看更多 <i class="fa-solid fa-arrow-right ml-1"></i></a></div>';
            return;
        }
        
        echo '<nav class="flex items-center justify-center gap-2" aria-label="Pagination">';
        
        // Previous page
        if ($paged > 1) {
            echo '<a href="' . get_pagenum_link($paged - 1) . '" class="px-3 py-2 text-sm font-medium text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors">上一页</a>';
        }
        
        // Page numbers
        if ($max_page > $range) {
            if ($paged < $range) {
                for ($i = 1; $i <= ($range + 1); $i++) {
                    if ($i == $paged) {
                        echo '<a href="' . get_pagenum_link($i) . '" class="px-3 py-2 text-sm font-medium bg-primary-500 text-white border border-primary-500 rounded-lg">' . $i . '</a>';
                    } else {
                        echo '<a href="' . get_pagenum_link($i) . '" class="px-3 py-2 text-sm font-medium text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors">' . $i . '</a>';
                    }
                }
            } elseif ($paged >= ($max_page - ceil(($range / 2)))) {
                for ($i = $max_page - $range; $i <= $max_page; $i++) {
                    if ($i == $paged) {
                        echo '<a href="' . get_pagenum_link($i) . '" class="px-3 py-2 text-sm font-medium bg-primary-500 text-white border border-primary-500 rounded-lg">' . $i . '</a>';
                    } else {
                        echo '<a href="' . get_pagenum_link($i) . '" class="px-3 py-2 text-sm font-medium text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors">' . $i . '</a>';
                    }
                }
            } elseif ($paged >= $range && $paged < ($max_page - ceil(($range / 2)))) {
                for ($i = ($paged - ceil($range / 2)); $i <= ($paged + ceil(($range / 2))); $i++) {
                    if ($i == $paged) {
                        echo '<a href="' . get_pagenum_link($i) . '" class="px-3 py-2 text-sm font-medium bg-primary-500 text-white border border-primary-500 rounded-lg">' . $i . '</a>';
                    } else {
                        echo '<a href="' . get_pagenum_link($i) . '" class="px-3 py-2 text-sm font-medium text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors">' . $i . '</a>';
                    }
                }
            }
        } else {
            for ($i = 1; $i <= $max_page; $i++) {
                if ($i == $paged) {
                    echo '<a href="' . get_pagenum_link($i) . '" class="px-3 py-2 text-sm font-medium bg-primary-500 text-white border border-primary-500 rounded-lg">' . $i . '</a>';
                } else {
                    echo '<a href="' . get_pagenum_link($i) . '" class="px-3 py-2 text-sm font-medium text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors">' . $i . '</a>';
                }
            }
        }
        
        // Next page
        if ($paged < $max_page) {
            echo '<a href="' . get_pagenum_link($paged + 1) . '" class="px-3 py-2 text-sm font-medium text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors">下一页</a>';
        }
        
        echo '<span class="px-3 py-2 text-sm text-slate-500 dark:text-slate-400">共 ' . $max_page . ' 页</span>';
        echo '</nav>';
    }
}

// Category display
function ztheme_category() {
    $category = get_the_category();
    $caturl = "/category/" . $category[0]->slug;
    echo "<a href='" . $caturl . "'>" . $category[0]->name . "</a>";
}

function get_ztheme_category() {
    $category = get_the_category();
    return $category[0]->name;
}

// Display thumbnail
function ztheme_thumb() {
    $template_uri = get_template_directory_uri();
    
    // CDN replacement
    if (!empty(of_get_option('cdn'))) {
        $siteurl = get_bloginfo('siteurl');
        $siteurl = str_replace('http://', '', $siteurl);
        $siteurl = str_replace('https://', '', $siteurl);
        $siteurl = rtrim($siteurl, '/');
    }
    
    if (has_post_thumbnail()) {
        $img_id = get_post_thumbnail_id();
        $img_url = wp_get_attachment_image_src($img_id, 'medium');
        $img_url = $img_url[0];
        
        if (!empty(of_get_option('cdn'))) {
            $siteurl = get_bloginfo('siteurl');
            $siteurl = str_replace(array('http://', 'https://'), '', $siteurl);
            $siteurl = rtrim($siteurl, '/');
            $img_url = str_replace("{$siteurl}/wp-content/uploads/", of_get_option('cdn') . "/wp-content/uploads/", $img_url);
        }
        
        echo '<a href="' . get_permalink() . '"><img src="' . $img_url . '" alt="' . get_the_title() . '" class="w-full h-full object-cover" loading="lazy"></a>';
    } else {
        $rand = rand(1, 5);
        $img_url = $template_uri . '/static/images/rand' . $rand . '.jpg';
        
        if (!empty(of_get_option('cdn'))) {
            $siteurl = get_bloginfo('siteurl');
            $siteurl = str_replace(array('http://', 'https://'), '', $siteurl);
            $siteurl = rtrim($siteurl, '/');
            $img_url = str_replace("{$siteurl}/wp-content/themes/", of_get_option('cdn') . "/wp-content/themes/", $img_url);
        }
        
        echo '<a href="' . get_permalink() . '"><img src="' . $img_url . '" alt="' . get_the_title() . '" class="w-full h-full object-cover" loading="lazy"></a>';
    }
}

// Post views
function ztheme_get_post_views($post_id) {
    $count_key = 'views';
    $count = get_post_meta($post_id, $count_key, true);
    if ($count == '') {
        delete_post_meta($post_id, $count_key);
        add_post_meta($post_id, $count_key, '0');
        $count = '0';
    }
    echo number_format_i18n($count);
}

function ztheme_set_post_views() {
    global $post;
    $post_id = @$post->ID;
    $count_key = 'views';
    $count = get_post_meta($post_id, $count_key, true);
    
    if (is_single() || is_page()) {
        if ($count == '') {
            delete_post_meta($post_id, $count_key);
            add_post_meta($post_id, $count_key, '0');
        } else {
            update_post_meta($post_id, $count_key, $count + 1);
        }
    }
}
add_action('get_header', 'ztheme_set_post_views');

// Breadcrumbs
function ztheme_breadcrumbs() {
    $chevron = '<i class="fa-solid fa-chevron-right text-xs text-slate-300 dark:text-slate-600"></i>';
    $home_icon = '<i class="fa-solid fa-house text-xs"></i>';
    $before = '<span class="text-slate-400 dark:text-slate-500 font-medium">';
    $after = '</span>';
    
    if (!is_home() && !is_front_page() || is_paged()) {
        echo '<nav class="flex items-center flex-wrap gap-y-1 text-sm" aria-label="Breadcrumb">';
        echo '<a href="' . home_url() . '" class="inline-flex items-center gap-1.5 text-slate-500 dark:text-slate-400 hover:text-primary-500 dark:hover:text-primary-400 transition-colors">' . $home_icon . '首页</a>';
        echo '<span class="mx-1.5">' . $chevron . '</span>';
        
        if (is_category()) {
            global $wp_query;
            $cat_obj = $wp_query->get_queried_object();
            $thisCat = $cat_obj->term_id;
            $thisCat = get_category($thisCat);
            $parentCat = get_category($thisCat->parent);
            if ($thisCat->parent != 0) {
                $cat_code = get_category_parents($parentCat, TRUE, ' <span class="mx-1.5">' . $chevron . '</span> ');
                $cat_code = str_replace('<a', '<a class="text-slate-500 dark:text-slate-400 hover:text-primary-500 dark:hover:text-primary-400 transition-colors"', $cat_code);
                echo $cat_code;
            }
            echo $before . single_cat_title('', false) . $after;
        } elseif (is_single()) {
            if (get_post_type() != 'post') {
                $post_type = get_post_type_object(get_post_type());
                $slug = $post_type->rewrite;
                echo '<a href="' . home_url() . '/' . $slug['slug'] . '/" class="text-slate-500 dark:text-slate-400 hover:text-primary-500 dark:hover:text-primary-400 transition-colors">' . $post_type->labels->singular_name . '</a>';
                echo '<span class="mx-1.5">' . $chevron . '</span>';
                echo $before . get_the_title() . $after;
            } else {
                $cat = get_the_category();
                $cat = $cat[0];
                $cat_code = get_category_parents($cat, TRUE, ' <span class="mx-1.5">' . $chevron . '</span> ');
                $cat_code = str_replace('<a', '<a class="text-slate-500 dark:text-slate-400 hover:text-primary-500 dark:hover:text-primary-400 transition-colors"', $cat_code);
                echo $cat_code;
                echo $before . get_the_title() . $after;
            }
        } elseif (is_page()) {
            echo $before . get_the_title() . $after;
        } elseif (is_search()) {
            echo $before . '搜索结果: ' . get_search_query() . $after;
        } elseif (is_tag()) {
            echo $before . '标签: ' . single_tag_title('', false) . $after;
        } elseif (is_author()) {
            global $author;
            $userdata = get_userdata($author);
            echo $before . '作者: ' . $userdata->display_name . $after;
        } elseif (is_404()) {
            echo $before . '页面未找到' . $after;
        }
        
        if (get_query_var('paged')) {
            if (is_category() || is_day() || is_month() || is_year() || is_search() || is_tag() || is_author()) {
                echo ' <span class="text-slate-400 ml-1">(第 ' . get_query_var('paged') . ' 页)</span>';
            }
        }
        
        echo '</nav>';
    }
}

// SEO meta tags
function ztheme_seo() {
    $keywords = !empty(of_get_option('keywords')) ? of_get_option('keywords') : get_bloginfo('name');
    $description = !empty(of_get_option('description')) ? of_get_option('description') : get_bloginfo('description');
    
    if (is_home() || is_front_page()) {
        echo '<meta name="keywords" content="' . esc_attr($keywords) . '" />' . "\n\t";
        echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
    } elseif (is_category() || is_tag()) {
        $cat = get_ztheme_category();
        echo '<meta name="keywords" content="' . esc_attr($cat) . '" />' . "\n\t";
        echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
    } elseif (is_search()) {
        $s = isset($_GET['s']) ? strip_tags($_GET['s']) : '';
        echo '<meta name="keywords" content="' . esc_attr($s) . '" />' . "\n\t";
        echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
    } elseif (is_single()) {
        $keywords = get_the_tag_list('', ', ', '');
        $keywords = explode(",", $keywords);
        $newkey = '';
        foreach ($keywords as $value) {
            $value = strip_tags($value);
            $value = trim($value);
            $newkey = $value . ',' . $newkey;
        }
        $category = get_the_category();
        $newkey = $newkey . $category[0]->name;
        
        global $post;
        $description = ztheme_get_excerpt_text($post, 160);
        if ('' === $description) {
            $content_text = ztheme_clean_post_text($post->post_content);
            $description  = mb_substr($content_text, 0, 160, 'UTF-8');
            if (mb_strlen($content_text, 'UTF-8') > 160) {
                $description .= '...';
            }
        }
        
        echo '<meta name="keywords" content="' . esc_attr($newkey) . '" />' . "\n\t";
        echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
    } elseif (is_page()) {
        $page_excerpt = ztheme_get_excerpt_text(get_queried_object_id(), 160);
        if ('' !== $page_excerpt) {
            $description = $page_excerpt;
        }
        echo '<meta name="keywords" content="' . esc_attr($keywords) . '" />' . "\n\t";
        echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
    } else {
        echo '<meta name="keywords" content="' . esc_attr($keywords) . '" />' . "\n\t";
        echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
    }
}

// Page title
function ztheme_title() {
    if (is_home() || is_front_page()) {
        bloginfo('name');
        echo ' - ';
        bloginfo('description');
    } elseif (is_category() || is_tag()) {
        $cat = get_ztheme_category();
        echo $cat . ' - ';
        bloginfo('name');
    } elseif (is_search()) {
        $s = isset($_GET['s']) ? strip_tags($_GET['s']) : '';
        echo "【" . $s . "】的搜索结果 - ";
        bloginfo('name');
    } elseif (is_single() || is_page()) {
        the_title();
        echo ' - ';
        bloginfo('name');
    } else {
        bloginfo('name');
        echo ' - ';
        bloginfo('description');
    }
}

// Keep the document title format consistent with the theme
add_filter('document_title_parts', function ($parts) {
    if (is_search()) {
        $parts['title'] = '【' . get_search_query() . '】的搜索结果';
    } elseif (is_404()) {
        $parts['title']   = get_bloginfo('name', 'display');
        $parts['tagline'] = get_bloginfo('description', 'display');
        $parts['site']    = '';
    }
    return $parts;
});

// Use a consistent zh-CN language attribute
add_filter('language_attributes', function ($output) {
    return preg_replace('/lang="[^"]*"/', 'lang="zh-CN"', $output, 1);
});

// Do not index 404 pages
add_filter('wp_robots', 'ztheme_robots_404');
function ztheme_robots_404($robots) {
    if (is_404()) {
        return wp_robots_no_robots($robots);
    }
    return $robots;
}

// Canonical URL for the home page and archives (WordPress core handles singular pages)
add_action('wp_head', 'ztheme_canonical_url', 1);
function ztheme_canonical_url() {
    if (is_singular() || is_404() || is_search() || is_feed()) {
        return;
    }

    if (!is_home() && !is_front_page() && !is_archive()) {
        return;
    }

    $url = ztheme_current_url();
    if (empty($url)) {
        return;
    }

    echo '<link rel="canonical" href="' . esc_url($url) . '" />' . "\n";
}

// Current canonical URL used by the canonical tag and JSON-LD
function ztheme_current_url() {
    if (is_singular()) {
        return get_permalink();
    }

    $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
    $url   = get_pagenum_link($paged);
    $parts = wp_parse_url($url);
    $path  = !empty($parts['path']) ? $parts['path'] : '/';
    $url   = home_url($path);

    // Keep pagination when the site uses plain permalinks, drop tracking parameters.
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query_args);
        $query_args = array_intersect_key($query_args, array_flip(array('paged', 'page')));
        if (!empty($query_args)) {
            $url = add_query_arg($query_args, $url);
        }
    }

    return $url;
}

// Convert post content or an excerpt to plain text
function ztheme_clean_post_text($text, $limit = 0) {
    $text = strip_shortcodes((string) $text);
    $text = preg_replace('/```.*?```/s', ' ', $text);
    $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $text);
    $text = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $text);
    $text = preg_replace('/^\s{0,3}#{1,6}\s*/m', '', $text);
    $text = preg_replace('/^\s{0,3}>\s?/m', '', $text);
    $text = preg_replace('/^\s*(?:[-*+]|\d+\.)\s+/m', '', $text);
    $text = wp_strip_all_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text);
    $text = trim($text);

    if ($limit > 0 && mb_strlen($text, 'UTF-8') > $limit) {
        $text = mb_substr($text, 0, $limit, 'UTF-8') . '…';
    }

    return $text;
}

// Manual or AI excerpt as plain text; empty when the post has no excerpt
function ztheme_get_excerpt_text($post = null, $limit = 0) {
    $post = get_post($post);
    if (!$post || !has_excerpt($post)) {
        return '';
    }

    return ztheme_clean_post_text($post->post_excerpt, $limit);
}

// Clean text for structured data descriptions
function ztheme_schema_description($post = null) {
    $post = get_post($post);
    if (!$post) {
        return '';
    }

    $text = ztheme_get_excerpt_text($post);
    if ('' === $text) {
        $text = ztheme_clean_post_text($post->post_content);
    }

    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, 160, 'UTF-8');
    }
    return substr($text, 0, 160);
}

// Breadcrumb items used by JSON-LD
function ztheme_get_breadcrumb_items() {
    $items = array(
        array('name' => '首页', 'url' => home_url('/')),
    );

    if (is_front_page() || is_home()) {
        return $items;
    }

    if (is_category()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            foreach (array_reverse(get_ancestors($term->term_id, 'category')) as $ancestor_id) {
                $ancestor = get_term($ancestor_id, 'category');
                if ($ancestor && !is_wp_error($ancestor)) {
                    $items[] = array('name' => $ancestor->name, 'url' => get_category_link($ancestor));
                }
            }
            $items[] = array('name' => $term->name, 'url' => get_category_link($term));
        }
    } elseif (is_tag()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $items[] = array('name' => $term->name, 'url' => get_term_link($term));
        }
    } elseif (is_author()) {
        $author = get_queried_object();
        if ($author instanceof WP_User) {
            $items[] = array('name' => $author->display_name, 'url' => get_author_posts_url($author->ID));
        }
    } elseif (is_single()) {
        $categories = get_the_category();
        if (!empty($categories)) {
            $cat = $categories[0];
            foreach (array_reverse(get_ancestors($cat->term_id, 'category')) as $ancestor_id) {
                $ancestor = get_term($ancestor_id, 'category');
                if ($ancestor && !is_wp_error($ancestor)) {
                    $items[] = array('name' => $ancestor->name, 'url' => get_category_link($ancestor));
                }
            }
            $items[] = array('name' => $cat->name, 'url' => get_category_link($cat));
        }
        $items[] = array('name' => get_the_title(), 'url' => get_permalink());
    } elseif (is_page()) {
        foreach (array_reverse(get_post_ancestors(get_the_ID())) as $ancestor_id) {
            $items[] = array('name' => get_the_title($ancestor_id), 'url' => get_permalink($ancestor_id));
        }
        $items[] = array('name' => get_the_title(), 'url' => get_permalink());
    } elseif (is_archive()) {
        $title = wp_strip_all_tags(get_the_archive_title());
        if ($title !== '') {
            $items[] = array('name' => $title, 'url' => ztheme_current_url());
        }
    } elseif (is_search()) {
        return array();
    }

    return $items;
}

// JSON-LD structured data
add_action('wp_head', 'ztheme_json_ld', 20);
function ztheme_json_ld() {
    if (is_404() || is_search() || is_feed()) {
        return;
    }

    $home_url   = home_url('/');
    $site_name  = get_bloginfo('name');
    $language   = 'zh-CN';
    $graph      = array();

    $website = array(
        '@type'       => 'WebSite',
        '@id'         => $home_url . '#website',
        'url'         => $home_url,
        'name'        => $site_name,
        'description' => get_bloginfo('description'),
        'inLanguage'  => $language,
    );

    if (is_home() || is_front_page()) {
        $website['potentialAction'] = array(
            '@type'       => 'SearchAction',
            'target'      => array(
                '@type'       => 'EntryPoint',
                'urlTemplate' => $home_url . '?s={search_term_string}',
            ),
            'query-input' => 'required name=search_term_string',
        );
    }
    $graph[] = $website;

    $organization = array(
        '@type' => 'Organization',
        '@id'   => $home_url . '#organization',
        'name'  => $site_name,
        'url'   => $home_url,
    );
    $logo = get_site_icon_url(512);
    if (!$logo) {
        $custom_logo_id = get_theme_mod('custom_logo');
        if ($custom_logo_id) {
            $logo = wp_get_attachment_image_url($custom_logo_id, 'full');
        }
    }
    if ($logo) {
        $organization['logo'] = array(
            '@type' => 'ImageObject',
            'url'   => $logo,
        );
    }
    $graph[] = $organization;

    if (is_singular('post')) {
        global $post;

        $author_id   = (int) $post->post_author;
        $author_name = get_the_author_meta('display_name', $author_id);
        if (!$author_name) {
            $author_name = get_the_author_meta('nickname', $author_id);
        }
        $author_url = get_author_posts_url($author_id);

        $author = array(
            '@type' => 'Person',
            '@id'   => $author_url . '#person',
            'name'  => $author_name,
            'url'   => $author_url,
        );
        $avatar = get_avatar_url($author_id, array('size' => 96));
        if ($avatar) {
            $author['image'] = $avatar;
        }
        $same_as = array();
        foreach (array('github', 'twitter', 'weibo') as $social_key) {
            $social_url = of_get_option($social_key);
            if (!empty($social_url) && is_string($social_url) && filter_var($social_url, FILTER_VALIDATE_URL)) {
                $same_as[] = $social_url;
            }
        }
        if (!empty($same_as)) {
            $author['sameAs'] = array_values(array_unique($same_as));
        }
        $graph[] = $author;

        $post_url    = get_permalink($post);
        $image       = get_the_post_thumbnail_url($post, 'full');
        if (!$image) {
            if (preg_match('/<img[^>]+src=[\'"]([^\'"]+)[\'"]/i', $post->post_content, $matches)) {
                $image = $matches[1];
            } elseif (preg_match('/!\[[^\]]*\]\(([^)\s]+)/', $post->post_content, $matches)) {
                $image = $matches[1];
            }
        }
        if ($image && strpos($image, '//') === 0) {
            $image = set_url_scheme($image);
        } elseif ($image && strpos($image, '/') === 0) {
            $image = home_url($image);
        }

        $categories = get_the_category($post->ID);
        $tags       = get_the_tags($post->ID);
        $keywords   = array();
        if ($tags) {
            foreach ($tags as $tag) {
                $keywords[] = $tag->name;
            }
        }

        $article = array(
            '@type'            => 'BlogPosting',
            '@id'              => $post_url . '#article',
            'mainEntityOfPage' => array(
                '@type' => 'WebPage',
                '@id'   => $post_url,
            ),
            'headline'         => get_the_title($post),
            'description'      => ztheme_schema_description($post),
            'datePublished'    => get_the_date('c', $post),
            'dateModified'     => get_the_modified_date('c', $post),
            'author'           => array('@id' => $author_url . '#person'),
            'publisher'        => array('@id' => $home_url . '#organization'),
            'isPartOf'         => array('@id' => $home_url . '#website'),
            'inLanguage'       => $language,
            'commentCount'     => (int) get_comments_number($post),
        );
        if ($image) {
            $article['image'] = array(esc_url_raw($image));
        }
        if (!empty($categories)) {
            $article['articleSection'] = $categories[0]->name;
        }
        if (!empty($keywords)) {
            $article['keywords'] = implode(', ', $keywords);
        }
        $graph[] = $article;
    } elseif (is_page()) {
        global $post;
        $page_url = get_permalink($post);
        $graph[]  = array(
            '@type'       => 'WebPage',
            '@id'         => $page_url . '#webpage',
            'url'         => $page_url,
            'name'        => get_the_title($post),
            'description' => ztheme_schema_description($post),
            'isPartOf'    => array('@id' => $home_url . '#website'),
            'inLanguage'  => $language,
        );
    }

    $breadcrumbs = ztheme_get_breadcrumb_items();
    if (count($breadcrumbs) > 1) {
        $breadcrumb_items = array();
        foreach ($breadcrumbs as $index => $crumb) {
            $item = array(
                '@type'    => 'ListItem',
                'position' => $index + 1,
                'name'     => $crumb['name'],
            );
            if (!empty($crumb['url'])) {
                $item['item'] = $crumb['url'];
            }
            $breadcrumb_items[] = $item;
        }
        $graph[] = array(
            '@type'           => 'BreadcrumbList',
            '@id'             => ztheme_current_url() . '#breadcrumb',
            'itemListElement' => $breadcrumb_items,
        );
    }

    if (empty($graph)) {
        return;
    }

    $data = array(
        '@context' => 'https://schema.org',
        '@graph'   => $graph,
    );

    echo '<script type="application/ld+json">'
        . wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
        . '</script>' . "\n";
}


// Display articles by category
function ztheme_get_article($cid, $num, $cat_title, $cat_url = '') {
    $cat_url = get_category_link(intval($cid));
    echo '<div class="card p-6">';
    echo '<h3 class="text-lg font-semibold mb-4 pb-2 border-b border-slate-200 dark:border-slate-700"><a href="' . $cat_url . '" class="text-slate-800 dark:text-slate-100 hover:text-primary-500 dark:hover:text-primary-400 transition-colors">' . $cat_title . '</a></h3>';
    echo '<ul class="space-y-2">';
    
    $args = array(
        'cat' => $cid,
        'posts_per_page' => $num,
    );
    query_posts($args);
    if (have_posts()) : while (have_posts()) : the_post();
        $articlelink = get_the_permalink();
        $articletitle = get_the_title();
        echo '<li class="truncate">';
        echo '<a href="' . $articlelink . '" class="text-sm text-slate-600 dark:text-slate-400 hover:text-primary-500 dark:hover:text-primary-400 transition-colors">' . $articletitle . '</a>';
        echo '</li>';
    endwhile; endif;
    wp_reset_query();
    
    echo '</ul>';
    echo '</div>';
}
add_action('wp_article', 'ztheme_get_article');

// Single post info
function ztheme_single_info() {
    global $post;
    $categories = get_the_category($post->ID);
}

// Like button AJAX handler
add_action('wp_ajax_nopriv_ztheme_like', 'ztheme_like');
add_action('wp_ajax_ztheme_like', 'ztheme_like');
function ztheme_like() {
    global $wpdb, $post;
    $id = $_POST["um_id"];
    $action = $_POST["um_action"];
    
    if ($action == 'ding') {
        $raters = get_post_meta($id, 'ztheme_ding', true);
        $expire = time() + 99999999;
        $domain = ($_SERVER['HTTP_HOST'] != 'localhost') ? $_SERVER['HTTP_HOST'] : false;
        setcookie('ztheme_ding_' . $id, $id, $expire, '/', $domain, false);
        
        if (!$raters || !is_numeric($raters)) {
            update_post_meta($id, 'ztheme_ding', 1);
        } else {
            update_post_meta($id, 'ztheme_ding', ($raters + 1));
        }
        
        echo get_post_meta($id, 'ztheme_ding', true);
    }
    
    die;
}

// Featured posts - get card image URL
function ztheme_get_featured_card_image($post_id) {
    // 1. Featured image
    if (has_post_thumbnail($post_id)) {
        $img_id = get_post_thumbnail_id($post_id);
        $img_url = wp_get_attachment_image_url($img_id, 'medium_large');
        if ($img_url) {
            if (!empty(of_get_option('cdn'))) {
                $siteurl = get_bloginfo('siteurl');
                $siteurl = str_replace(array('http://', 'https://'), '', $siteurl);
                $siteurl = rtrim($siteurl, '/');
                $img_url = str_replace("{$siteurl}/wp-content/uploads/", of_get_option('cdn') . "/wp-content/uploads/", $img_url);
            }
            return $img_url;
        }
    }
    
    // 2. First image in post content (HTML or Markdown)
    $post = get_post($post_id);
    if ($post) {
        $content = $post->post_content;
        $img_url = '';
        
        // Try HTML <img> first
        preg_match_all('/<img[^>]+src=[\'"]([^\'"]+)[\'"][^>]*>/i', $content, $html_matches);
        if (!empty($html_matches[1][0])) {
            $img_url = $html_matches[1][0];
        }
        
        // Try Markdown ![alt](url)
        if (empty($img_url)) {
            preg_match_all('/!\[([^\]]*)\]\(([^)]+)\)/i', $content, $md_matches);
            if (!empty($md_matches[2][0])) {
                $img_url = $md_matches[2][0];
            }
        }
        
        if (!empty($img_url)) {
            if (!empty(of_get_option('cdn'))) {
                $siteurl = get_bloginfo('siteurl');
                $siteurl = str_replace(array('http://', 'https://'), '', $siteurl);
                $siteurl = rtrim($siteurl, '/');
                $img_url = str_replace("{$siteurl}/wp-content/uploads/", of_get_option('cdn') . "/wp-content/uploads/", $img_url);
            }
            return $img_url;
        }
    }
    
    return '';
}

// Render featured card image HTML with fallback
function ztheme_render_featured_card_image($post_id, $title) {
    $img_url = ztheme_get_featured_card_image($post_id);
    
    if ($img_url) {
        echo '<img src="' . esc_url($img_url) . '" alt="' . esc_attr($title) . '" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" loading="lazy" />';
    } else {
        $first_char = mb_substr($title, 0, 1, 'UTF-8');
        if (empty($first_char)) $first_char = '?';
        echo '<div class="w-full h-full flex items-center justify-center bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-700 dark:to-slate-600"><span class="text-5xl font-bold text-slate-400 dark:text-slate-500">' . esc_html($first_char) . '</span></div>';
    }
}

// Get featured post IDs from option
function ztheme_get_featured_post_ids() {
    $raw = of_get_option('home_featured_posts');
    if (empty($raw)) return array();
    
    $ids = array();
    $lines = array_filter(explode("\n", str_replace("\r\n", "\n", $raw)));
    foreach ($lines as $line) {
        $id = intval(trim($line));
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    return array_unique($ids);
}

// Editor QuickTags buttons (HTML/Text editor)
add_action('after_wp_tiny_mce', 'ztheme_after_wp_tiny_mce');
function ztheme_after_wp_tiny_mce($mce_settings) {
?>
<script type="text/javascript">
QTags.addButton( 'wp_page', '分页', "<!--nextpage-->\n", "" );
QTags.addButton( 'hr', 'MD分割线', "___\n", "" );
QTags.addButton( 'h1', 'h1', "# ", "" );
QTags.addButton( 'h2', 'h2', "## ", "" );
QTags.addButton( 'h3', 'h3', "### ", "" );
QTags.addButton( 'syntax', '贴代码', "```\n\n```", "" );
QTags.addButton( 'nofollow', 'nofollow', "<a href = \"URL\" title = \"标题\" rel=\"nofollow\" target = \"_blank\">链接文本</a>", "" );
QTags.addButton( 'mdimg', 'MD图像', "![]()", "" );
QTags.addButton( 'mdurl', 'MD链接', "[]()", "" );
</script>
<?php
}

// Editor MCE buttons (Visual editor)
function ztheme_add_editor_buttons($buttons) {
    $buttons[] = 'fontselect';
    $buttons[] = 'fontsizeselect';
    $buttons[] = 'cleanup';
    $buttons[] = 'styleselect';
    $buttons[] = 'hr';
    $buttons[] = 'del';
    $buttons[] = 'sub';
    $buttons[] = 'sup';
    $buttons[] = 'copy';
    $buttons[] = 'paste';
    $buttons[] = 'cut';
    $buttons[] = 'undo';
    $buttons[] = 'image';
    $buttons[] = 'anchor';
    $buttons[] = 'backcolor';
    $buttons[] = 'wp_page';
    $buttons[] = 'charmap';
    return $buttons;
}
add_filter("mce_buttons_3", "ztheme_add_editor_buttons");
