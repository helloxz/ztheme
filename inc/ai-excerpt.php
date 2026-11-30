<?php
/**
 * ztheme AI excerpt generator
 *
 * Adds an "AI 生成摘要" button to the excerpt meta box and generates
 * an SEO friendly summary through an OpenAI chat compatible endpoint.
 *
 * @package ztheme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Read an AI option with the ai_ prefix.
 */
function ztheme_ai_option($name, $default = '') {
    return of_get_option('ai_' . $name, $default);
}

/**
 * API key. A constant in wp-config.php takes precedence over the option.
 */
function ztheme_ai_get_api_key() {
    if (defined('ZTHEME_AI_API_KEY') && '' !== trim((string) ZTHEME_AI_API_KEY)) {
        return trim((string) ZTHEME_AI_API_KEY);
    }

    return trim((string) ztheme_ai_option('api_key', ''));
}

/**
 * Endpoint normalized to a chat/completions URL.
 */
function ztheme_ai_get_endpoint() {
    $endpoint = trim((string) ztheme_ai_option('endpoint', ''));
    if ('' === $endpoint || !preg_match('#^https?://#i', $endpoint)) {
        return '';
    }

    $endpoint = rtrim($endpoint, '/');
    if (!preg_match('#/chat/completions$#i', $endpoint)) {
        $endpoint .= '/chat/completions';
    }

    return $endpoint;
}

/**
 * Model name.
 */
function ztheme_ai_get_model() {
    return trim((string) ztheme_ai_option('model', ''));
}

/**
 * Whether thinking should be disabled for this request.
 */
function ztheme_ai_thinking_disabled() {
    return (bool) ztheme_ai_option('disable_thinking', false);
}

/**
 * Whether the feature is enabled and fully configured.
 */
function ztheme_ai_is_enabled() {
    if (!ztheme_ai_option('enabled', false)) {
        return false;
    }

    return '' !== ztheme_ai_get_endpoint()
        && '' !== ztheme_ai_get_api_key()
        && '' !== ztheme_ai_get_model();
}

/**
 * Load the admin script on post editing screens that support excerpts.
 */
add_action('admin_enqueue_scripts', 'ztheme_ai_enqueue_admin_assets');
function ztheme_ai_enqueue_admin_assets($hook) {
    if (!in_array($hook, array('post.php', 'post-new.php'), true) || !ztheme_ai_is_enabled()) {
        return;
    }

    $screen = get_current_screen();
    if (!$screen || 'post' !== $screen->base || !post_type_supports($screen->post_type, 'excerpt')) {
        return;
    }

    $script_path = get_template_directory() . '/static/js/admin-ai-excerpt.js';
    $version     = file_exists($script_path) ? (string) filemtime($script_path) : wp_get_theme()->get('Version');

    wp_enqueue_script(
        'ztheme-ai-excerpt',
        get_template_directory_uri() . '/static/js/admin-ai-excerpt.js',
        array(),
        $version,
        true
    );

    wp_localize_script('ztheme-ai-excerpt', 'zthemeAI', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('ztheme_ai_excerpt'),
        'strings' => array(
            'button'     => 'AI 生成摘要',
            'generating' => '生成中…',
            'saved'      => '已生成摘要，请点「更新」保存。',
            'empty'      => '当前文章内容为空，无法生成。',
            'overwrite'  => '摘要框里已有内容，确定要用 AI 生成的内容覆盖吗？',
        ),
    ));
}

/**
 * Turn stored or editor content into plain text for the prompt.
 */
function ztheme_ai_source_text($text) {
    $text = (string) $text;
    $text = preg_replace('/<(?:br|\/p|\/div|\/li|\/h[1-6])\s*\/?>/i', ' ', $text);
    $text = strip_shortcodes($text);
    $text = preg_replace('/```.*?```/s', ' ', $text);
    $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $text);
    $text = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $text);
    $text = preg_replace('/^\s{0,3}#{1,6}\s*/m', '', $text);
    $text = preg_replace('/^\s{0,3}>\s?/m', '', $text);
    $text = preg_replace('/^\s*(?:[-*+]|\d+\.)\s+/m', '', $text);
    $text = wp_strip_all_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text);

    return trim($text);
}

/**
 * Clean the model output so it fits an excerpt field.
 */
function ztheme_ai_clean_summary($text) {
    $text = (string) $text;
    $text = preg_replace('/<(?:br|\/p|\/div|\/li|\/h[1-6])\s*\/?>/i', ' ', $text);
    $text = wp_strip_all_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', $text);
    $text = preg_replace('/```.*?```/s', ' ', $text);
    $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $text);
    $text = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $text);
    $text = preg_replace('/\*\*(.*?)\*\*/su', '$1', $text);
    $text = preg_replace('/`([^`]*)`/u', '$1', $text);
    $text = preg_replace('/^\s*#{1,6}\s*/u', '', $text);
    $text = preg_replace('/\s+/u', ' ', $text);
    $text = trim($text);
    $text = preg_replace('/^[\s"\'“”‘’「」『』《》]+|[\s"\'“”‘’「」『』《》]+$/u', '', $text);
    $text = preg_replace('/^(?:摘要|总结|文章摘要|AI\s*摘要)\s*[：:]\s*/u', '', $text);

    return trim($text);
}

/**
 * Keep a summary near 80 chars and never above 100.
 */
function ztheme_ai_limit_summary($text, $max = 100) {
    $text = trim((string) $text);
    if ('' === $text) {
        return '';
    }

    if (mb_strlen($text, 'UTF-8') <= $max) {
        return $text;
    }

    $cut = mb_substr($text, 0, $max, 'UTF-8');

    if (preg_match('/^(.{60,}?[。！？!?])/us', $cut, $matches)) {
        return trim($matches[1]);
    }

    $comma = mb_strrpos($cut, '，', 0, 'UTF-8');
    if (false !== $comma && $comma >= 60) {
        return mb_substr($cut, 0, $comma, 'UTF-8') . '…';
    }

    return mb_substr($text, 0, $max - 1, 'UTF-8') . '…';
}

/**
 * Message from a failed API response.
 */
function ztheme_ai_error_message($body, $code) {
    $data    = json_decode((string) $body, true);
    $message = '';

    if (is_array($data)) {
        if (isset($data['error']['message'])) {
            $message = $data['error']['message'];
        } elseif (isset($data['message']) && is_string($data['message'])) {
            $message = $data['message'];
        } elseif (isset($data['error']) && is_string($data['error'])) {
            $message = $data['error'];
        }
    }

    if ('' === $message) {
        $message = wp_strip_all_tags((string) $body);
    }

    $message = trim(preg_replace('/\s+/u', ' ', $message));
    if (mb_strlen($message, 'UTF-8') > 160) {
        $message = mb_substr($message, 0, 160, 'UTF-8') . '…';
    }

    if ('' === $message) {
        return '接口返回错误（HTTP ' . (int) $code . '）。';
    }

    return '接口返回错误（HTTP ' . (int) $code . '）：' . $message;
}

/**
 * Read the assistant content, ignoring reasoning fields.
 */
function ztheme_ai_extract_content($body) {
    $data = json_decode((string) $body, true);
    if (!is_array($data) || empty($data['choices'][0]['message'])) {
        return '';
    }

    $content = isset($data['choices'][0]['message']['content']) ? $data['choices'][0]['message']['content'] : '';

    if (is_array($content)) {
        $parts = array();
        foreach ($content as $part) {
            if (is_string($part)) {
                $parts[] = $part;
            } elseif (is_array($part) && isset($part['text'])) {
                $parts[] = $part['text'];
            }
        }
        $content = implode(' ', $parts);
    }

    return trim((string) $content);
}

/**
 * Request arguments for wp_remote_post().
 */
function ztheme_ai_request_args($payload) {
    return array(
        'timeout'     => 60,
        'redirection' => 2,
        'httpversion' => '1.1',
        'headers'     => array(
            'Authorization' => 'Bearer ' . ztheme_ai_get_api_key(),
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ),
        'body'        => wp_json_encode($payload),
    );
}

/**
 * AJAX handler: generate an excerpt from the current post content.
 */
add_action('wp_ajax_ztheme_ai_excerpt', 'ztheme_ai_ajax_generate_excerpt');
function ztheme_ai_ajax_generate_excerpt() {
    if (!check_ajax_referer('ztheme_ai_excerpt', 'nonce', false)) {
        wp_send_json_error(array('message' => '安全校验失败，请刷新页面后重试。'));
    }

    if (!ztheme_ai_is_enabled()) {
        wp_send_json_error(array('message' => 'AI 摘要功能未启用，或接口信息未填写完整。'));
    }

    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;

    if ($post_id > 0) {
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('message' => '没有权限编辑这篇文章。'));
        }
    } elseif (!current_user_can('edit_posts')) {
        wp_send_json_error(array('message' => '没有权限生成摘要。'));
    }

    $title   = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
    $content = isset($_POST['content']) ? (string) wp_unslash($_POST['content']) : '';

    // Fall back to the stored post when the editor values are missing.
    if ($post_id > 0 && ('' === $title || '' === $content)) {
        $post = get_post($post_id);
        if ($post) {
            if ('' === $title) {
                $title = get_the_title($post);
            }
            if ('' === $content) {
                $content = $post->post_content;
            }
        }
    }

    $title   = ztheme_ai_source_text($title);
    $content = ztheme_ai_source_text($content);
    $content = mb_substr($content, 0, 6000, 'UTF-8');

    if ('' === $title && '' === $content) {
        wp_send_json_error(array('message' => '文章标题和正文都为空，无法生成摘要。'));
    }

    $system_prompt = '你是一位资深中文编辑，擅长为博客文章撰写符合 SEO 要求的摘要。';

    $user_prompt = "请根据下面的文章生成一段中文摘要，要求：\n"
        . "1. 80 字左右，不要超过 100 个字；\n"
        . "2. 概括文章核心内容，保留关键信息（对象、方法、结果或结论）；\n"
        . "3. 只输出摘要正文：不要标题、不要引号、不要 Markdown、不要「摘要：」之类的前缀，不要以「本文」「这篇文章」开头；\n"
        . "4. 不要编造文章中不存在的信息。\n\n"
        . "标题：" . $title . "\n\n"
        . "正文：\n" . $content;

    $thinking_disabled = ztheme_ai_thinking_disabled();

    $payload = array(
        'model'    => ztheme_ai_get_model(),
        'messages' => array(
            array('role' => 'system', 'content' => $system_prompt),
            array('role' => 'user', 'content' => $user_prompt),
        ),
        'stream'   => false,
    );

    if ($thinking_disabled) {
        $payload['enable_thinking'] = false;
    }

    /**
     * Filter the request body before it is sent.
     */
    $payload = apply_filters('ztheme_ai_request_payload', $payload, $post_id);

    $endpoint = ztheme_ai_get_endpoint();
    $response = wp_remote_post($endpoint, ztheme_ai_request_args($payload));

    if (is_wp_error($response)) {
        wp_send_json_error(array('message' => '请求接口失败：' . $response->get_error_message()));
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = (string) wp_remote_retrieve_body($response);

    // Some compatible gateways reject enable_thinking with a 400/422.
    // Retry once without it so the button still works there.
    if (in_array($code, array(400, 422), true) && $thinking_disabled && isset($payload['enable_thinking'])) {
        unset($payload['enable_thinking']);
        $retry = wp_remote_post($endpoint, ztheme_ai_request_args($payload));

        if (!is_wp_error($retry)) {
            $retry_code = (int) wp_remote_retrieve_response_code($retry);
            if ($retry_code >= 200 && $retry_code < 300) {
                $response = $retry;
                $code     = $retry_code;
                $body     = (string) wp_remote_retrieve_body($retry);
            }
        }
    }

    if ($code < 200 || $code >= 300) {
        wp_send_json_error(array('message' => ztheme_ai_error_message($body, $code)));
    }

    $summary = ztheme_ai_extract_content($body);
    $summary = ztheme_ai_clean_summary($summary);
    $summary = ztheme_ai_limit_summary($summary, 100);

    if ('' === $summary) {
        wp_send_json_error(array('message' => '接口返回了空内容，请检查模型名称或稍后重试。'));
    }

    wp_send_json_success(array(
        'excerpt' => $summary,
        'length'  => mb_strlen($summary, 'UTF-8'),
    ));
}
