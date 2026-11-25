// Formulário de aceite de convite de equipe (/convite/equipe/{token}).
// Rodado pelo SPA por convenção de slug (`convite` -> initConvite) e também na carga direta
// do link que chega por e-mail — que é o caminho real desta tela.
//
// Máscara aqui é conveniência de teclado, NÃO validação: colar, autofill e POST direto passam
// por fora. A régua de verdade é o backend (App\Rules\TelefoneBr + Password::min(8)...).
function initConvite() {
    const form = document.getElementById('convite-form');

    if (!form || form.dataset.conviteInit === '1') {
        return;
    }
    form.dataset.conviteInit = '1';

    aplicarMascaras(form);
    ligarOlhoDeSenha(form);
    ligarForcaDeSenha(form);
}

// ---------------------------------------------------------------- máscaras

function apenasDigitos(valor) {
    return (valor || '').replace(/\D/g, '');
}

// (00) 0000-0000 para fixo e (00) 00000-0000 para celular. O formato só muda quando o
// 11º dígito chega, então digitar um fixo não fica com o hífen fora de lugar no meio.
function formatarTelefone(valor) {
    const d = apenasDigitos(valor).slice(0, 11);

    if (d.length === 0) return '';
    if (d.length <= 2) return `(${d}`;
    if (d.length <= 6) return `(${d.slice(0, 2)}) ${d.slice(2)}`;
    if (d.length <= 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`;

    return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`;
}

// Nome aceita letra (com acento), espaço, apóstrofo e hífen. Dígito e pontuação caem fora:
// o campo alimenta `users.name`, que aparece em e-mail, PDF e trilha de auditoria.
function formatarNome(valor) {
    return (valor || '')
        .replace(/[^\p{L}\s'-]/gu, '')
        .replace(/\s{2,}/g, ' ')
        .replace(/^\s+/, '');
}

function aplicarMascaras(form) {
    const formatadores = {
        // Telefone é tratado pelo runtime compartilhado, inclusive colagem com +55.
        nome: formatarNome,
    };

    form.querySelectorAll('[data-mascara]').forEach((campo) => {
        const formatar = formatadores[campo.dataset.mascara];
        if (!formatar) {
            return;
        }

        const aplicar = () => {
            const noFim = campo.selectionStart === campo.value.length;
            const antes = campo.value;
            const depois = formatar(antes);

            if (antes === depois) {
                return;
            }

            const caret = campo.selectionStart;
            campo.value = depois;

            // Reposiciona o cursor: no fim continua no fim; no meio, compensa os caracteres
            // que a máscara inseriu, senão editar o DDD joga o cursor pro começo.
            if (noFim) {
                campo.setSelectionRange(depois.length, depois.length);
            } else {
                const delta = depois.length - antes.length;
                const alvo = Math.max(0, caret + delta);
                campo.setSelectionRange(alvo, alvo);
            }
        };

        campo.addEventListener('input', aplicar);
        // Colar e autofill não disparam o mesmo caminho em todo browser.
        campo.addEventListener('blur', aplicar);
        aplicar();
    });
}

// ------------------------------------------------------------ olho de senha

function ligarOlhoDeSenha(form) {
    form.querySelectorAll('.senha-toggle').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.target);
            if (!input) {
                return;
            }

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

// ---------------------------------------------------------- força de senha

// Espelha a validação do backend: min 8 + letra + número são OBRIGATÓRIOS; maiúscula,
// símbolo e comprimento só movem o medidor. Nada aqui bloqueia o submit — a régua final
// (incl. `uncompromised`, que precisa de rede) é do servidor.
function avaliarSenha(senha) {
    const requisitos = {
        tamanho: senha.length >= 8,
        letra: /\p{L}/u.test(senha),
        numero: /\d/.test(senha),
        extra: /\p{Lu}/u.test(senha) && /[^\p{L}\d\s]/u.test(senha),
    };

    const base = requisitos.tamanho && requisitos.letra && requisitos.numero;
    const bonus = (/\p{Lu}/u.test(senha) ? 1 : 0)
        + (/[^\p{L}\d\s]/u.test(senha) ? 1 : 0)
        + (senha.length >= 12 ? 1 : 0);

    let nivel = 'vazio';
    if (senha.length > 0) {
        if (!base) {
            nivel = 'fraca';
        } else if (bonus >= 2) {
            nivel = 'forte';
        } else {
            nivel = 'media';
        }
    }

    return { requisitos, nivel };
}

const NIVEIS = {
    vazio: { rotulo: '-', cor: '#6b7280', largura: 0 },
    fraca: { rotulo: 'Fraca', cor: '#dc2626', largura: 33 },
    media: { rotulo: 'Média', cor: '#b45309', largura: 66 },
    forte: { rotulo: 'Forte', cor: '#047857', largura: 100 },
};

function ligarForcaDeSenha(form) {
    const senha = form.querySelector('[data-senha-forca]');
    const confirmacao = form.querySelector('[data-senha-confirmacao]');
    const barra = form.querySelector('[data-forca-barra]');
    const rotulo = form.querySelector('[data-forca-rotulo]');
    const match = form.querySelector('[data-senha-match]');

    if (!senha) {
        return;
    }

    const itens = {};
    form.querySelectorAll('[data-req]').forEach((li) => {
        itens[li.dataset.req] = li;
    });

    function pintar() {
        const { requisitos, nivel } = avaliarSenha(senha.value);
        const estado = NIVEIS[nivel];

        if (barra) {
            barra.style.width = `${estado.largura}%`;
            barra.style.backgroundColor = estado.cor;
        }
        if (rotulo) {
            rotulo.textContent = estado.rotulo;
            rotulo.style.color = estado.cor;
        }

        Object.keys(itens).forEach((chave) => {
            const li = itens[chave];
            const ok = !!requisitos[chave];
            // Recomendação atendida fica verde igual; não atendida NÃO fica vermelha,
            // porque ela não reprova o cadastro — só empurra a senha pra cima.
            li.style.color = ok ? 'var(--ui-tint-green-text)' : 'var(--ui-text-muted)';
            const marca = li.querySelector('[data-req-marca]');
            if (marca) {
                marca.textContent = ok ? '✓' : '○';
            }
        });
    }

    function conferir() {
        if (!match || !confirmacao) {
            return;
        }

        if (confirmacao.value.length === 0) {
            match.textContent = '';
            return;
        }

        const igual = confirmacao.value === senha.value;
        match.textContent = igual ? 'As senhas conferem.' : 'As senhas não conferem.';
        match.style.color = igual ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-red-text)';
    }

    senha.addEventListener('input', () => {
        pintar();
        conferir();
    });

    if (confirmacao) {
        confirmacao.addEventListener('input', conferir);
    }

    pintar();
    conferir();
}

window.initConvite = initConvite;

// A tela chega por link de e-mail (carga direta), então não dá pra depender só do
// dispatcher do SPA — ele roda depois e apenas quando o #app existe.
document.addEventListener('DOMContentLoaded', () => {
    try {
        initConvite();
    } catch (e) {
        /* noop */
    }
});
