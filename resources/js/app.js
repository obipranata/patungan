const scan = document.querySelector('#scan');

if (scan) {
    const files = scan.querySelectorAll('input[type=file]');
    const button = scan.querySelector('button');
    const status = scan.querySelector('[role=status]');
    const filename = scan.querySelector('#filename');
    const hint = filename.textContent;

    function refresh() {
        const file = Array.from(files).find(input => input.files.length)?.files[0];
        const oversized = file && file.size > 5 * 1024 * 1024;
        filename.textContent = oversized ? 'Ukuran foto maksimal 5 MB.' : file?.name || hint;
        button.hidden = !file || oversized;
        button.disabled = false;
        status.hidden = true;
    }

    files.forEach(input => input.addEventListener('change', () => {
        if (input.files.length) {
            files.forEach(other => { if (other !== input) other.value = ''; });
        }
        refresh();
    }));

    scan.addEventListener('submit', event => {
        if (button.disabled || button.hidden) {
            event.preventDefault();
            return;
        }
        button.disabled = true;
        status.hidden = false;
    });
    window.addEventListener('pageshow', refresh);
    refresh();
}

document.querySelectorAll('[data-copy]').forEach(button => {
    const label = button.textContent;
    button.addEventListener('click', async () => {
        const source = document.getElementById(button.dataset.copy);
        const clone = source.cloneNode(true);
        clone.querySelectorAll('button, [data-omit]').forEach(node => node.remove());
        const text = source.value || Array.from(clone.querySelectorAll('h1, h2, p, .row'))
            .map(line => Array.from(line.childNodes).map(node => node.textContent.trim()).join(' ').trim())
            .join('\n');
        try {
            await navigator.clipboard.writeText(text);
            button.textContent = 'Tersalin!';
        } catch {
            window.prompt('Salin teks berikut', text);
        }
        setTimeout(() => { button.textContent = label; }, 2000);
    });
});
