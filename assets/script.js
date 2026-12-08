document.addEventListener('DOMContentLoaded', () => {
    const imageInput = document.querySelector('[data-image-input]');
    const fileName = document.querySelector('[data-file-name]');
    const imagePreview = document.querySelector('[data-image-preview]');

    if (imageInput && fileName && imagePreview) {
        imageInput.addEventListener('change', () => {
            const [file] = imageInput.files;
            if (!file) {
                fileName.textContent = 'No image selected';
                imagePreview.hidden = true;
                imagePreview.removeAttribute('src');
                return;
            }

            fileName.textContent = `${file.name} (${Math.ceil(file.size / 1024)} KB)`;
            imagePreview.src = URL.createObjectURL(file);
            imagePreview.hidden = false;
        });
    }

    document.querySelectorAll('[data-upload-form], [data-quiz-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const submitButton = form.querySelector('[data-submit-button]');
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = 'Processing...';
            }
        });
    });

    document.querySelectorAll('[data-delete-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm('Delete this exam and all of its saved questions and submissions?')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-delete-student-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm('Delete this student username?')) {
                event.preventDefault();
            }
        });
    });

    const roleTabs = document.querySelectorAll('[data-role-tab]');
    const rolePanels = document.querySelectorAll('[data-role-panel]');

    roleTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const role = tab.dataset.roleTab;
            roleTabs.forEach((item) => {
                const isSelected = item === tab;
                item.classList.toggle('active', isSelected);
                item.setAttribute('aria-selected', String(isSelected));
            });
            rolePanels.forEach((panel) => {
                const isSelected = panel.dataset.rolePanel === role;
                panel.hidden = !isSelected;
                if (isSelected) {
                    panel.querySelector('input:not([type="hidden"])')?.focus();
                }
            });
        });
    });
});
