(function () {
    'use strict';

    const roleHelp = {
        admin: 'Administrador recebe acesso a todos os módulos. Somente o dono pode conceder este papel.',
        operador: 'Preset operacional: painel, clientes, documentos e consultas. Os módulos podem ser personalizados.',
        leitura: 'Preset de consulta: nenhuma alteração de dados é permitida, mesmo nos módulos liberados.',
    };

    function readPresets() {
        const source = document.getElementById('team-role-presets');
        if (!source) {
            return {};
        }

        try {
            return JSON.parse(source.textContent || '{}');
        } catch (error) {
            console.error('[Equipe] Não foi possível carregar os presets de permissões.', error);
            return {};
        }
    }

    function permissionCheckboxes(form) {
        return Array.from(form.querySelectorAll('[data-team-permission]'));
    }

    function syncRoleState(form, role, presets, applyPreset) {
        const rolePreset = presets[role] || {};
        const isAdmin = role === 'admin';

        permissionCheckboxes(form).forEach((checkbox) => {
            if (applyPreset || isAdmin) {
                checkbox.checked = Boolean(rolePreset[checkbox.dataset.teamPermission]);
            }

            checkbox.disabled = isAdmin;
            const label = checkbox.closest('label');
            if (label) {
                label.style.opacity = isAdmin ? '0.65' : '';
            }
        });

        const help = form.querySelector('[data-team-role-help]');
        if (help) {
            help.textContent = roleHelp[role] || 'Selecione os módulos que esta pessoa poderá acessar.';
        }
    }

    function bindPermissionForm(form, presets) {
        if (form.dataset.teamPermissionsBound === '1') {
            return;
        }

        const roleSelect = form.querySelector('[data-team-role]');
        if (!roleSelect) {
            return;
        }

        form.dataset.teamPermissionsBound = '1';
        syncRoleState(form, roleSelect.value, presets, false);
        roleSelect.addEventListener('change', () => {
            syncRoleState(form, roleSelect.value, presets, true);
        });
    }

    /**
     * Botões "+50 / +100 / +200" do teto de gasto. Somam ao valor que já está no campo em vez
     * de substituí-lo: repassar é acrescentar ao que a pessoa já tem, e o gesto mental do dono
     * é "mando mais R$ 100", não "recalculo o total".
     */
    function bindCota(form) {
        if (form.dataset.cotaBound === '1') {
            return;
        }
        const campo = form.querySelector('[data-cota-campo]');
        if (!campo) {
            return;
        }

        form.dataset.cotaBound = '1';
        form.querySelectorAll('[data-cota-somar]').forEach((botao) => {
            botao.addEventListener('click', () => {
                const atual = parseFloat(campo.value || '0') || 0;
                const passo = parseFloat(botao.dataset.cotaSomar || '0') || 0;
                campo.value = (Math.round((atual + passo) * 100) / 100).toFixed(2);
                campo.focus();
            });
        });
    }

    /**
     * Navega para `url` PELO SPA, e não por `form.submit()`/`location`.
     *
     * `form.submit()` é navegação nativa: recarrega a página inteira, e numa recarga o
     * `initEquipe` só volta a rodar por causa da auto-invocação no fim deste arquivo. Passar
     * pelo SPA mantém os filtros vivos entre um clique e o outro — que era o defeito: o
     * primeiro filtro aplicava, e depois dele nenhum controle respondia mais.
     *
     * O gesto é um clique num `<a data-link>` de verdade porque é isso que o `spa.js`
     * intercepta (delegação no `body`). Fora de `/app/*` ou sem SPA, o browser navega
     * normalmente — o mesmo link serve nos dois casos.
     */
    function navegarTrilha(url) {
        const a = document.createElement('a');
        a.href = url;
        a.setAttribute('data-link', '');
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        setTimeout(() => a.remove(), 0);
    }

    /**
     * Filtros da trilha: aplicam na MUDANÇA do controle, sem botão "Filtrar" (design system).
     * O estado do filtro continua sendo a URL, então deep link, voltar e paginação seguem
     * valendo — o que muda é apenas quem navega (SPA, não recarga).
     *
     * Os chips de grupo são `<a>` no blade: funcionam sem JS nenhum e não dependem daqui.
     */
    function bindFiltrosTrilha(form) {
        if (form.dataset.trilhaBound === '1') {
            return;
        }
        form.dataset.trilhaBound = '1';

        form.querySelectorAll('select').forEach((select) => {
            select.addEventListener('change', () => {
                const url = new URL(form.getAttribute('action') || window.location.pathname, window.location.origin);
                new FormData(form).forEach((valor, chave) => {
                    if (valor !== '') {
                        url.searchParams.set(chave, valor);
                    }
                });
                navegarTrilha(url.pathname + (url.search || ''));
            });
        });
    }

    function initEquipe() {
        const presets = readPresets();
        document.querySelectorAll('[data-team-permissions-form]').forEach((form) => {
            bindPermissionForm(form, presets);
        });
        document.querySelectorAll('[data-cota-campo]').forEach((campo) => {
            const form = campo.closest('form');
            if (form) {
                bindCota(form);
            }
        });
        document.querySelectorAll('[data-trilha-filtros]').forEach(bindFiltrosTrilha);
    }

    window.initEquipe = initEquipe;

    // Primeira carga (hit direto na URL, recarga e primeira navegação SPA da sessão): o mapa
    // `_spaScriptInitializers` do spa.js só REEXECUTA o init de um arquivo que JÁ estava em
    // `_scriptsCarregados` — na carga inicial ele apenas semeia o <script> e não chama nada.
    // Sem esta auto-invocação os filtros da trilha ficavam mudos em toda carga cheia, que é
    // exatamente o que acontecia depois de aplicar o primeiro filtro.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initEquipe);
    } else {
        initEquipe();
    }
})();
