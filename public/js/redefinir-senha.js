function initRedefinirSenha() {
    const form = document.getElementById('redefinir-senha-form');
    if (!form) return;

    const newForm = form.cloneNode(true);
    form.parentNode.replaceChild(newForm, form);
    const freshForm = document.getElementById('redefinir-senha-form');
    const submitBtn = document.getElementById('redefinir-senha-submit-btn');
    if (!freshForm || !submitBtn) return;

    const originalButtonHTML = submitBtn.innerHTML;
    const alertBox = document.getElementById('redefinir-senha-alert');

    function showAlert(message) {
        if (alertBox) {
            alertBox.textContent = message || 'Não foi possível redefinir a senha. Tente novamente.';
            alertBox.classList.remove('hidden');
        }
    }

    function resetButton() {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalButtonHTML;
        submitBtn.blur();
    }

    function handleSubmit(e) {
        e.preventDefault();
        e.stopPropagation();

        if (submitBtn.disabled) return;

        if (alertBox) alertBox.classList.add('hidden');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span>Redefinindo...</span>';

        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (!token) {
            showAlert('Sessão expirada. Recarregue a página e tente novamente.');
            resetButton();
            return;
        }

        const formData = new FormData(e.target);

        fetch('/redefinir-senha', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token,
            },
        })
            .then((response) => response.json())
            .then((data) => {
                if (data.success) {
                    if (typeof showToast === 'function') {
                        showToast(data.message, 'success');
                    }
                    setTimeout(() => {
                        window.location.href = data.redirect;
                    }, 1200);
                    return;
                }

                let mensagem = data.message;
                if (data.errors) {
                    const grupo = Object.values(data.errors)[0];
                    mensagem = Array.isArray(grupo) ? grupo[0] : (data.message || mensagem);
                }
                showAlert(mensagem);
                resetButton();
            })
            .catch(() => {
                showAlert('Erro ao redefinir a senha. Tente novamente.');
                resetButton();
            });
    }

    freshForm.addEventListener('submit', handleSubmit, { once: false });

    // Botão "ver senha": alterna password/text e troca o ícone. Chegou junto com o redesenho de
    // 2026-08-19 — a tela agora tem os dois campos de senha com olho, como o cadastro.
    freshForm.querySelectorAll('.senha-toggle').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.target);
            if (!input) return;

            const revelar = input.type === 'password';
            input.type = revelar ? 'text' : 'password';
            btn.setAttribute('aria-label', revelar ? 'Ocultar senha' : 'Mostrar senha');

            const eye = btn.querySelector('.icon-eye');
            const eyeOff = btn.querySelector('.icon-eye-off');
            if (eye && eyeOff) {
                eye.classList.toggle('hidden', revelar);
                eyeOff.classList.toggle('hidden', !revelar);
            }
        });
    });
}

window.initRedefinirSenha = initRedefinirSenha;

// `layouts/auth` não carrega o bundle do SPA, que era quem chamava esta função na primeira
// carga. Sem isto o formulário cai no POST nativo e o olho de senha fica morto. O init clona o
// form, então rodar duas vezes não duplica listener.
document.addEventListener('DOMContentLoaded', () => {
    try {
        initRedefinirSenha();
    } catch (e) {
        /* noop */
    }
});
