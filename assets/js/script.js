document.addEventListener('DOMContentLoaded', () => {
    const ruta = document.querySelector('#ruta');
    const archivo = document.querySelector('#archivo');
    let nombreAutomatico = archivo ? archivo.value.trim() === '' : false;

    if (archivo) {
        archivo.addEventListener('input', () => {
            nombreAutomatico = archivo.value.trim() === '';
        });
    }

    if (ruta && archivo) {
        const completarNombre = () => {
            if (!nombreAutomatico && archivo.value.trim() !== '') return;
            const partes = ruta.value.trim().split(/[\\/]+/).filter(Boolean);
            archivo.value = partes.length ? partes[partes.length - 1] : '';
            nombreAutomatico = true;
        };
        ruta.addEventListener('input', completarNombre);
        ruta.addEventListener('paste', () => setTimeout(completarNombre));
    }

    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            const target = document.querySelector(button.dataset.copy);
            if (!target) return;
            try {
                await navigator.clipboard.writeText(target.textContent.trim());
                const original = button.textContent;
                button.textContent = 'Copiado';
                setTimeout(() => button.textContent = original, 1400);
            } catch {
                window.prompt('Copia la ruta:', target.textContent.trim());
            }
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });

    const alert = document.querySelector('.alert');
    if (alert) {
        setTimeout(() => {
            alert.style.transition = 'opacity .3s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 350);
        }, 5000);
    }
});
