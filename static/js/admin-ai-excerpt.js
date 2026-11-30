/**
 * ztheme admin AI excerpt
 * Adds an "AI 生成摘要" button to the excerpt meta box.
 */
(function () {
    'use strict';

    var cfg = window.zthemeAI;
    if (!cfg) {
        return;
    }

    function ready(fn) {
        if (document.readyState !== 'loading') {
            fn();
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    ready(function () {
        var box = document.getElementById('postexcerpt');
        var textarea = document.getElementById('excerpt');
        if (!box || !textarea) {
            return;
        }

        var inside = box.querySelector('.inside');
        if (!inside) {
            return;
        }

        // Only inject once.
        if (document.getElementById('ztheme-ai-excerpt-btn')) {
            return;
        }

        var actions = document.createElement('div');
        actions.className = 'ztheme-ai-excerpt-actions';
        actions.style.cssText = 'display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-top:8px;';

        var message = document.createElement('span');
        message.className = 'ztheme-ai-excerpt-message';
        message.style.cssText = 'font-size:12px;line-height:1.4;color:#646970;';

        var button = document.createElement('button');
        button.type = 'button';
        button.id = 'ztheme-ai-excerpt-btn';
        button.className = 'button button-secondary';
        button.textContent = cfg.strings.button;

        actions.appendChild(message);
        actions.appendChild(button);
        inside.appendChild(actions);

        function setMessage(text, isError) {
            message.textContent = text || '';
            message.style.color = isError ? '#d63638' : '#646970';
        }

        function getTitle() {
            var input = document.getElementById('title');
            return input ? input.value : '';
        }

        function getPostId() {
            var input = document.getElementById('post_ID');
            var id = input ? parseInt(input.value, 10) : 0;
            return isNaN(id) ? 0 : id;
        }

        function getContent() {
            if (window.tinymce && window.tinymce.get) {
                var editor = window.tinymce.get('content');
                if (editor && !editor.isHidden()) {
                    return editor.getContent({ format: 'raw' });
                }
            }

            var input = document.getElementById('content');
            return input ? input.value : '';
        }

        function fillExcerpt(value) {
            textarea.value = value;
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            textarea.dispatchEvent(new Event('change', { bubbles: true }));
        }

        button.addEventListener('click', function () {
            if (button.disabled) {
                return;
            }

            var title = getTitle();
            var content = getContent();

            if (!title.replace(/\s+/g, '') && !content.replace(/\s+/g, '')) {
                setMessage(cfg.strings.empty, true);
                return;
            }

            if (textarea.value.trim() && !window.confirm(cfg.strings.overwrite)) {
                return;
            }

            var originalLabel = button.textContent;
            button.disabled = true;
            button.textContent = cfg.strings.generating;
            setMessage('');

            var data = new FormData();
            data.append('action', 'ztheme_ai_excerpt');
            data.append('nonce', cfg.nonce);
            data.append('post_id', String(getPostId()));
            data.append('title', title);
            data.append('content', content.slice(0, 40000));

            fetch(cfg.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: data
            })
                .then(function (response) {
                    return response.json().catch(function () {
                        return null;
                    });
                })
                .then(function (json) {
                    if (!json) {
                        throw new Error('服务器返回了无法解析的内容。');
                    }
                    if (!json.success) {
                        throw new Error((json.data && json.data.message) || '生成失败，请稍后重试。');
                    }
                    fillExcerpt(json.data.excerpt);
                    setMessage(cfg.strings.saved, false);
                })
                .catch(function (error) {
                    setMessage(error && error.message ? error.message : '生成失败，请稍后重试。', true);
                })
                .finally(function () {
                    button.disabled = false;
                    button.textContent = originalLabel;
                });
        });
    });
}());
