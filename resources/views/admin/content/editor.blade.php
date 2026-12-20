<script>
    {
        const wrapper = document.getElementById('rich-editor');
        const editor = document.getElementById('editor-content');
        const input = document.getElementById('body');
        const source = document.getElementById('editor-source');
        const toggle = document.getElementById('toggle-source');
        const title = document.getElementById('title');
        const slug = document.getElementById('slug');
        const searchTitle = document.getElementById('seo-title');
        const searchDescription = document.getElementById('seo-description');
        const summary = document.getElementById('summary');
        const baseUrl = {{ Illuminate\Support\Js::from(url('/')) }};
        const updatePreview = () => {
            const heading = searchTitle.value.trim() || title.value.trim();
            const description = searchDescription.value.trim() || summary.value.trim();
            document.getElementById('seo-preview-title').textContent = heading;
            document.getElementById('seo-preview-address').textContent = baseUrl + '/' + slug.value.trim();
            document.getElementById('seo-preview-description').textContent = description;
            document.getElementById('seo-preview-length').textContent = `Title: ${heading.length} characters. Description: ${description.length} characters.`;
        };
        [title, slug, searchTitle, searchDescription, summary].forEach(field => field.addEventListener('input', updatePreview));
        updatePreview();
        let previousSource = input.value;
        if (@json($editorHtml)) {
            wrapper.hidden = false;
            source.hidden = true;
            editor.innerHTML = input.value;
        } else {
            input.readOnly = true;
        }

        editor.addEventListener('input', () => { input.value = editor.innerHTML; });
        editor.addEventListener('paste', event => {
            event.preventDefault();
            document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
        });
        editor.addEventListener('drop', event => event.preventDefault());

        wrapper.querySelectorAll('button').forEach(button => {
            if (button !== toggle) {
                button.addEventListener('mousedown', event => event.preventDefault());
            }
        });
        wrapper.querySelectorAll('[data-format]').forEach(button => {
            button.addEventListener('click', () => {
                if (!source.hidden) return;
                editor.focus();
                document.execCommand(button.dataset.format, false, button.dataset.value ?? null);
                input.value = editor.innerHTML;
            });
        });
        document.getElementById('make-link').addEventListener('click', () => {
            if (!source.hidden) return;
            const url = window.prompt('Enter a link address');
            if (url && /^(https?:\/\/|\/(?!\/)|#)/i.test(url)) {
                editor.focus();
                document.execCommand('createLink', false, url);
                input.value = editor.innerHTML;
            }
        });
        document.getElementById('insert-editor-block')?.addEventListener('click', () => {
            if (!source.hidden) return;
            const name = document.getElementById('editor-block').value;
            const library = {{ \Illuminate\Support\Js::from($reusableBlocks ?? []) }};
            if (name.startsWith('saved:')) {
                const html = library[name.slice(6)];
                if (!html) return;
                editor.focus();
                document.execCommand('insertHTML', false, html);
                input.value = editor.innerHTML;
                return;
            }
            const url = (label, link = false) => {
                const value = window.prompt(label)?.trim();
                return value && (/^https?:\/\//i.test(value) || /^\/(?!\/)/.test(value) || (link && value.startsWith('#'))) ? value : null;
            };
            const element = (tag, text, attrs = {}) => {
                const node = document.createElement(tag);
                if (text) node.textContent = text;
                for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
                return node;
            };
            const image = () => {
                const src = url('Image address');
                return src && element('img', '', { src, alt: window.prompt('Describe the image') ?? '' });
            };
            let block;
            switch (name) {
                case 'image':
                    block = image();
                    break;
                case 'gallery': {
                    const images = [image(), image()].filter(Boolean);
                    if (!images.length) return;
                    block = element('div', '', { class: 'post-block-columns' });
                    block.append(...images);
                    break;
                }
                case 'video': {
                    const src = url('Video file address');
                    if (!src) return;
                    block = element('video', '', { src, controls: '' });
                    break;
                }
                case 'embed': {
                    const src = url('HTTPS YouTube embed address');
                    if (!src || !/^https:\/\/(?:www\.)?youtube(?:-nocookie)?\.com\/embed\/[\w-]+(?:\?.*)?$/i.test(src)) return;
                    block = element('iframe', '', { src, title: 'YouTube video' });
                    break;
                }
                case 'button': {
                    const href = url('Button link address', true);
                    if (!href) return;
                    block = element('a', window.prompt('Button label') || 'Learn more', { href, class: 'button' });
                    break;
                }
                case 'table': {
                    block = element('table');
                    const head = block.createTHead().insertRow();
                    for (const text of ['Column one', 'Column two']) head.append(element('th', text, { scope: 'col' }));
                    const row = block.createTBody().insertRow();
                    row.insertCell().textContent = 'First value';
                    row.insertCell().textContent = 'Second value';
                    break;
                }
                case 'columns':
                    block = element('div', '', { class: 'post-block-columns' });
                    block.append(element('p', 'First column'), element('p', 'Second column'));
                    break;
                case 'callout':
                    block = element('aside', '', { class: 'post-block-callout' });
                    block.append(element('h2', 'Callout heading'), element('p', 'Callout text'));
                    break;
                default:
                    block = element('p', 'Write your paragraph here.');
            }
            if (!block) return;
            editor.focus();
            document.execCommand('insertHTML', false, block.outerHTML);
            input.value = editor.innerHTML;
        });
        toggle.addEventListener('click', () => {
            if (source.hidden) {
                previousSource = input.value;
                source.hidden = false;
                editor.hidden = true;
                toggle.textContent = 'Edit visually';
                toggle.setAttribute('aria-expanded', 'true');
                input.focus();
            } else {
                if (input.value !== previousSource) {
                    window.alert('Save your HTML changes before switching back to visual editing.');
                    return;
                }
                editor.hidden = false;
                source.hidden = true;
                toggle.textContent = 'Edit HTML';
                toggle.setAttribute('aria-expanded', 'false');
            }
        });
    }
</script>
