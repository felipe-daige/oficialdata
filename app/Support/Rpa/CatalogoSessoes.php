<?php

namespace App\Support\Rpa;

/**
 * Catálogo único das sessões logadas e dos Chromes que as seguram — o que o painel
 * `/app/admin/sessoes`, os alertas e o runbook leem (docs/plataforma/rpa/sessoes-logadas.md).
 *
 * Não guarda estado: o estado vem do `JuntasSessaoVigia` (sinais por alvo) e as fontes à venda de
 * cada sinal vêm do `JuntasSessaoVigia::mapaVenda()`. Aqui fica o que não muda a cada minuto: o que
 * a sessão é, quem a mantém, qual o teto conhecido e o passo exato de recuperação por causa.
 *
 * Classe e não `config/`: o display do Chrome muda a cada relançamento (era `:91`, virou `:92` no
 * reboot de 17/10), então os passos citam o RÓTULO e o painel mostra o display atual do inventário.
 */
final class CatalogoSessoes
{
    private const VNC_EPROC = 'Abrir VNC no display atual do Chrome do eproc (painel de sessões, bloco Chromes) e entrar pelo gov.br; depois `docker/rpa/ferramentas/login-humano-vnc.sh encadear --rotulo tjsp-eproc-processos --alvos ';

    private const RELANCAR_EPROC = 'Se o Chrome do eproc morreu, o religador o relança no mesmo perfil (`docker/rpa/ferramentas/chrome-perfil.sh /estado/chromes/eproc-processos/perfil`, porta efêmera no loopback); o dispositivo confiável fica no disco.';

    /**
     * @return array<string, array{rotulo: string, container: string, perfil: string, cdp: 'porta_dinamica'|'websocket_consentido', conta: string, abrir: string}>
     */
    public static function chromes(): array
    {
        return [
            'eproc_processos' => [
                'rotulo' => 'tjsp-eproc-processos',
                'container' => 'oficialdata-rpa-1',
                // No volume desde 20/11/2026 (era /tmp/login-humano-tjsp-eproc-processos/perfil).
                'perfil' => '/estado/chromes/eproc-processos/perfil',
                'cdp' => 'porta_dinamica',
                'conta' => 'gov.br PF, dispositivo confiável',
                'abrir' => self::RELANCAR_EPROC,
            ],
            'ecnpj' => [
                'rotulo' => 'ecnpj',
                'container' => 'oficialdata-rpa-1',
                // No volume desde 20/11/2026 (era /tmp/govbr-diagnostico-20261019/perfil, perdido num recreate).
                'perfil' => '/estado/chromes/ecnpj/perfil',
                'cdp' => 'websocket_consentido',
                'conta' => 'e-CNPJ F D D SERVICOS (Jus Postulandi e MTE)',
                // 19/11/2026: display :93, relançado no MESMO perfil; o atendente sobe por `docker/rpa/ferramentas/mte-atendente.sh` e o Permitir é clicado pela máquina.
                'abrir' => 'Relançar no MESMO perfil no display :93 (mesmas flags do :90) e rodar `docker/rpa/ferramentas/mte-atendente.sh`. Login gov.br por certificado e-CNPJ só pede captcha (dispositivo confiável).',
            ],
            // 22/12/2026: Chrome próprio do CIB (Receita, Sinter). Separado do :93 para um robô não derrubar o outro.
            'cib' => [
                'rotulo' => 'cib',
                'container' => 'oficialdata-rpa-1',
                'perfil' => '/estado/chromes/cib/perfil',
                'cdp' => 'websocket_consentido',
                'conta' => 'e-CNPJ F D D SERVICOS (CIB do imóvel)',
                'abrir' => 'Relançar no MESMO perfil no display :98 (mesmas flags do :90) e rodar `docker/rpa/ferramentas/cib-atendente.sh`. O login do portal e o do gov.br são feitos pelo atendente quando chega pedido (hCaptcha pelo 2Captcha, certificado e-CNPJ).',
            ],
            // 🔴 Acrescentado em 03/11/2026, e o motivo é uma divergência que custava passo errado:
            // o keep-alive das juntas e do PDPJ (`govbr-manter.mjs`) roda com
            // `--perfil /estado/chromes/govbr-recuperacao/perfil`, NÃO no Chrome do eproc, embora
            // as sessões `juntas` e `pdpj` apontassem para `eproc_processos`. Quem seguia o runbook
            // ia logar no navegador errado. Conferido no `ps` do `rpa-1`.
            'govbr_recuperacao' => [
                'rotulo' => 'govbr-recuperacao',
                'container' => 'oficialdata-rpa-1',
                'perfil' => '/estado/chromes/govbr-recuperacao/perfil',
                // 🔴 Migrado em 04/11/2026: este Chrome deixou de ter `--remote-debugging-port`.
                // Era a porta que fazia o gov.br recusar o login humano, e sem login a sessão não
                // tinha caminho de volta. O CDP agora entra pelo WebSocket consentido, habilitado
                // pela pref `devtools.remote_debugging.user-enabled` do perfil.
                'cdp' => 'websocket_consentido',
                'conta' => 'gov.br PF (keep-alive de JUCEMG e PDPJ)',
                'abrir' => 'Perfil em volume, sobrevive a recreate: abrir VNC no display dele (painel de sessões, bloco Chromes), entrar pelo gov.br e conferir `login-humano-vnc.sh manter-status`. Relançar SEM a porta de automação; a pref já está no perfil. Um clique em "Permitir" POR ORIGEM quando o keep-alive conectar.',
            ],
            // Acrescentado em 05/11/2026 para a cobertura processual do ES e REMEDIDO em 06/11.
            // 🔴 Login por CERTIFICADO A1, não gov.br: é a escolha que torna o relogin
            // automatizável, decisão do Felipe em 05/11.
            //
            // 🔴 Correção de 06/11: o PJe 2.x NÃO autentica certificado por mTLS de navegador — a
            // política `AutoSelectCertificateForUrls` não participa do fluxo. Quem assina é o
            // agente **PJe Office** (Java do CNJ) em `localhost:8800`, e por isso esta sessão
            // ganhou NÓ PRÓPRIO (`oficialdata-rpa-tjes-1`), com Xvfb `:99`, gerenciador de janelas
            // (sem ele o diálogo Swing abre em branco) e o A1 em `/var/www/A1.pfx`.
            //
            // 🔴 Chrome lançado SEM `--remote-debugging-port`, com a pref
            // `devtools.remote_debugging.user-enabled`: cada conexão CDP nova pede o clique
            // "Permitir a depuração remota?". Por isso existe a PONTE (`/estado/cdp-ponte.mjs`,
            // HTTP em `127.0.0.1:9333`), que segura uma conexão consentida e serve piloto, vigia de
            // 2FA e keep-alive. Script que abrir WebSocket próprio volta a exigir clique.
            //
            // ⚠️ A entrada do PJe do ES tem verificação humana da AWS WAF (grade de imagens). É o
            // único passo que não automatiza: VNC `5907`, humano resolve, o resto segue sozinho.
            'pje_tjes' => [
                'rotulo' => 'pje-tjes',
                'container' => 'oficialdata-rpa-tjes-1',
                'perfil' => '/estado/chrome-perfil',
                'cdp' => 'websocket_consentido',
                'conta' => 'certificado A1 da PJ, assinado pelo PJe Office (PJe 1º grau do ES)',
                'abrir' => 'Tudo em volume (`rpa_tjes_estado`), sobrevive a recreate. VNC no display :99 (porta 5907, DNAT só do IP do dono): passar a verificação humana da AWS WAF. Daí em diante é automático, `pje-piloto.mjs` clica "Certificado digital", `pje-senha-vigia.sh` digita a senha do A1 (de `/estado/a1-senha.txt`) no diálogo do PJe Office e `pje-2fa-vigia.mjs` conclui o TOTP do Keycloak. Keep-alive: `node /estado/pje-tjes-manter.mjs`.',
            ],
            // 🔴 Acrescentado em 04/11/2026: o TJTO saiu do Chrome do eproc. Enquanto o
            // `sigef-atendente` depender da API HTTP `/json/*`, o `:92` precisa manter a porta de
            // automação — e Chrome com a porta não recebe login humano do gov.br. O
            // `tjto-atendente` foi portado para o CDP consentido e dispensa a porta, então ganhou
            // navegador próprio, sem a flag, com perfil em volume (o do `:92` vive em `/tmp` e
            // morre no restart do contêiner).
            'tjto_humano' => [
                'rotulo' => 'tjto-humano',
                'container' => 'oficialdata-rpa-1',
                'perfil' => '/estado/chromes/tjto-humano/perfil',
                'cdp' => 'websocket_consentido',
                'conta' => 'gov.br PF (eproc TJTO 1º e 2º grau)',
                'abrir' => 'Display :96. Abrir VNC nele, entrar pelo gov.br nos DOIS graus do eproc TJTO e só então religar o atendente (`docker/rpa/ferramentas/tjto-atendente.sh`), clicando "Permitir" na primeira conexão. Relançar SEM a porta de automação: a pref já está no perfil.',
            ],
            // Segunda sessão PDPJ (19/11/2026): mesma fila do atendente, Chrome e login próprios.
            // Login pelo e-CNPJ (política managed) e relogin pelo freio do livro, sem humano.
            'pdpj_reserva' => [
                'rotulo' => 'pdpj-reserva',
                'container' => 'oficialdata-rpa-1',
                'perfil' => '/estado/chromes/pdpj-reserva/perfil',
                'cdp' => 'websocket_consentido',
                'conta' => 'certificado e-CNPJ via gov.br (reserva da busca processual PDPJ)',
                'abrir' => 'Display :97, perfil em volume. NÃO religa sozinho se o `rpa-1` reiniciar (igual ao :90): relançar Xvfb :97 + Chrome com as flags do :90 e a URL do portal PDPJ, SEM a porta de automação. O atendente reserva (`docker/rpa/ferramentas/pdpj-atendente.sh reserva`) reloga pelo certificado sob o freio.',
            ],
        ];
    }

    /**
     * @return array<string, array{nome: string, conta: string, chrome: ?string, modo: string, sinais: list<string>, mantem: string, teto: ?string, religa_sozinho: bool, experimental: bool, recuperar: array<string, string>}>
     */
    public static function sessoes(): array
    {
        return [
            'eproc_certidoes' => [
                'nome' => 'eproc certidões TJSP/TJSC', 'conta' => 'gov.br PF', 'chrome' => null, 'modo' => 'cookie_http',
                'sinais' => ['eproc_tjsp', 'eproc_tjsc', 'eproc_relogin'],
                // Relogin automático desde 19/11/2026: `eproc-certidoes-relogar.mjs --vigiar` no Chrome
                // `govbr-recuperacao` (:90) confere a cada 5 min, reloga pelo certificado sob o freio e
                // importa o jar pela rota de sempre. Sem saldo no solver, volta a exigir humano.
                'mantem' => '`tjsp-eproc:sessao-manter` */20 + vigia de relogin no rpa-1 (5 min, Chrome `govbr-recuperacao`)',
                'teto' => 'janela de 1 h, rolante', 'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => [
                    'silencio' => 'Conferir scheduler e rpa-1 (`docker logs --since 1h oficialdata-rpa-1 | grep eproc`); o jar fica preservado em /estado/tjsp-eproc. Vigia de relogin: `docker/rpa/ferramentas/eproc-certidoes-relogar.sh` (o religador do host sobe sozinho), log `/tmp/eproc-certidoes-relogar.log`.',
                    '*' => 'Primeiro o log do vigia (`/tmp/eproc-certidoes-relogar.log`): `FREIO_*` ou solver sem saldo pedem humano. À mão: VNC no Chrome `govbr-recuperacao`, abrir `https://certidoes.tjsp.jus.br/identificarSolicitante`, login gov.br pelo certificado e `node /estado/eproc-relogin/eproc-certidoes-relogar.mjs --uma tjsp` (e `tjsc`) no `rpa-1`.',
                ],
            ],
            'onr' => [
                'nome' => 'ONR / RI Digital', 'conta' => 'conta pj-a1 (nó rpa-onr)', 'chrome' => null, 'modo' => 'cookie_http',
                'sinais' => ['onr'],
                'mantem' => '`rpa:sessao-manter` de hora em hora', 'teto' => 'janela de 4 h, rolante',
                'religa_sozinho' => false, 'experimental' => false,
                'recuperar' => [
                    'silencio' => 'Conferir o scheduler e o nó `oficialdata-rpa-onr-1`; a manutenção é horária.',
                    '*' => 'Importar sessão nova: `php artisan rpa:sessao-importar` (login humano no portal).',
                ],
            ],
            'mte' => [
                'nome' => 'MTE · certidão de débitos (eProcesso SIT)', 'conta' => 'e-CNPJ', 'chrome' => 'ecnpj', 'modo' => 'aba_fixa',
                'sinais' => ['mte', 'mte_atendente'],
                'mantem' => '`mte-atendente` (renova a cada 300 s, batimento 30 s), por WebSocket consentido com clique automático', 'teto' => 'sessão deslizante de ~1 h',
                'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => [
                    // 🔴 Medido DUAS vezes em 06/11/2026 (01:25 e 02:59): se a aba estiver na tela de
                    // crash do Chrome ("Ah, não! … código de erro 9"), o diálogo de consentimento NÃO
                    // aparece — e estes displays não têm gerenciador de janelas, então não há Alt+Tab
                    // para procurá-lo. Recarregar a aba é o que faz o pedido nascer. Nas duas vezes o
                    // F5 resolveu em segundos depois de minutos procurando um diálogo inexistente.
                    'sem_chrome' => 'No VNC do Chrome do e-CNPJ: se a aba mostrar a tela de crash ("Ah, não!"), dar F5 PRIMEIRO, sem isso o diálogo de consentimento não nasce. Depois clicar Permitir (o atendente pede de novo a cada minuto). 🔴 Prazo: o teto é deslizante e quem renova é a conexão, então há de 24 a 55 min entre a queda e a expiração; passou disso, é login gov.br pelo e-CNPJ.',
                    'processo_parado' => 'Atendente parado: o religador do host sobe `docker/rpa/ferramentas/mte-atendente.sh` em até 10 min; à mão, o mesmo script.',
                    'caiu' => 'Sessão do eProcesso expirou: login gov.br pelo e-CNPJ no VNC do Chrome do e-CNPJ; o atendente percebe em até 60 s.',
                    '*' => 'Conferir `/estado/mte-atendente/status.json` e o log do atendente; não reiniciar o Chrome do e-CNPJ.',
                ],
            ],
            'cib' => [
                'nome' => 'Receita · CIB do imóvel (Sinter)', 'conta' => 'e-CNPJ', 'chrome' => 'cib', 'modo' => 'aba_fixa',
                'sinais' => ['cib_atendente'],
                'mantem' => '`cib-atendente` (batimento 30 s); sessão do portal de 1 h, refeita quando chega pedido (hCaptcha pelo 2Captcha + certificado)', 'teto' => 'sessão do portal de 1 h',
                'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => [
                    'processo_parado' => 'Atendente parado: o religador do host sobe `docker/rpa/ferramentas/cib-atendente.sh` em até 10 min; à mão, o mesmo script.',
                    'sem_chrome' => 'Relançar o Chrome do CIB no display :98 (`docker/rpa/ferramentas/chrome-perfil.sh /estado/chromes/cib/perfil`) e conferir o Permitir órfão.',
                    '*' => 'Conferir `/estado/cib-atendente/atendente.log` e o livro do 2Captcha em `/estado/cib-atendente/relogin-livro.jsonl`; sessão expirada é normal (o atendente reloga no próximo pedido).',
                ],
            ],
            'jus_postulandi' => [
                'nome' => 'Jus Postulandi · eproc SP 1º grau', 'conta' => 'e-CNPJ', 'chrome' => 'ecnpj', 'modo' => 'aba_fixa',
                'sinais' => [], 'mantem' => 'ninguém (uso do radar de distribuição)', 'teto' => null,
                'religa_sozinho' => false, 'experimental' => true,
                'recuperar' => ['*' => 'Experimental, sem fonte à venda: combinar com a sessão do radar antes de mexer.'],
            ],
            // 🔴 `chrome` NULO de propósito: esta sessão mora em DOIS navegadores (conferido em
            // 03/11/2026). JUCEMG é mantida no Chrome `govbr-recuperacao` do `rpa-1`; JUCEES e
            // JUCESE vivem no contêiner `rpa-humano-jucees`, em perfil próprio. O campo aceita um
            // Chrome só, e apontar para `eproc_processos` — como estava — mandava o operador logar
            // no navegador errado. O passo de recuperação nomeia os dois.
            //
            // ⚠️ Chrome de OUTRO contêiner não aparece no bloco "Chromes" do painel: o
            // `inventario-chromes.mjs` só lê o `/proc` do `rpa-1`. Lacuna conhecida, registrada em
            // docs/plataforma/rpa/organizacao-da-frota.md §9.3.
            // 06/12/2026 (Felipe): JUCEES e JUCESE paradas de propósito, sem fonte à venda e com login humano diário
            // (teto de 16h41); os contêineres delas pararam no reboot de 09/11. 07/12/2026: JUCEMG também, fora do
            // keep-alive e do relogin (gastava o teto mensal dos relogins). Nenhuma junta é vigiada.
            'juntas' => [
                'nome' => 'Juntas comerciais (paradas de propósito)', 'conta' => 'gov.br', 'chrome' => null, 'modo' => 'encadeado_govbr',
                'sinais' => [],
                'mantem' => '`govbr-manter.mjs` a cada 5 min', 'teto' => 'fixo: JUCEMG 10 h, Sigfácil (JUCEES/JUCESE) 16h41',
                // JUCEMG medida TRÊS vezes e o teto é fixo em ~10h03: 9h52 (login 04/11 04h15 →
                // queda 14h07), 10h03 (login 05/11 01h09 → queda 11h12) e 10h02m58s (login 05/11
                // 16h42 → queda 06/11 02h45, medida ao vivo). Duas das três caem no mesmo minuto,
                // então a previsão boa é 10h03 contados do login, não uma faixa. Ping não estende.
                'religa_sozinho' => false, 'experimental' => false,
                'recuperar' => [
                    'silencio' => 'Keep-alive parado: `scripts/rpa/govbr-manter-seguro.sh` (o religador do host faz isso sozinho em até 2 min). Sem `--relogar`, que usa 2Captcha pago.',
                    '*' => 'Paradas de propósito (JUCEES e JUCESE desde 06/12/2026, JUCEMG desde 07/12/2026), só com OK do Felipe para religar. JUCEMG: voltar `jucemg` aos alvos de `scripts/rpa/govbr-manter-seguro.sh`, logar no Chrome `govbr-recuperacao` e `login-humano-vnc.sh encadear --rotulo govbr-recuperacao --alvos jucemg`. JUCEES e JUCESE: subir o contêiner `rpa-humano-jucees` e logar no VNC do display :94 dele.',
                ],
            ],
            // Corrigido em 03/11/2026: o keep-alive do PDPJ roda no Chrome `govbr-recuperacao`
            // (`govbr-manter.mjs --perfil /estado/chromes/govbr-recuperacao/perfil --alvos
            // jucemg,pdpjprocessos,pdpjseeu`), não no Chrome do eproc. Conferido no `ps` do `rpa-1`.
            'pdpj' => [
                'nome' => 'PDPJ (processos e SEEU)', 'conta' => 'gov.br', 'chrome' => 'govbr_recuperacao', 'modo' => 'encadeado_govbr',
                // `pdpj_atendente` (18/11/2026): o processo que a busca processual usa (6 cards + reservas).
                // `pdpj_atendente_reserva` (19/11/2026): a segunda sessão, no Chrome `pdpj_reserva`.
                'sinais' => ['pdpjprocessos', 'pdpjseeu', 'pdpj_atendente', 'pdpj_atendente_reserva'],
                // Teto medido TRÊS vezes, com o keep-alive de 5 min rodando o tempo todo e sem que o
                // ping estendesse nada: 11h54 (login 04/11 04h15 → queda 16h09), 11h26 (login 05/11
                // 01h09 → queda 12h35) e 11h58m42s/11h59m00s (login 05/11 16h42 → queda 06/11
                // 04h41, medida ao vivo). Duas das três passam de 11h54, então ~11h55 prevê melhor
                // que ~11h30, e a de 11h26 é o ponto fora da curva. Os dois sinais caem JUNTOS, no mesmo
                // ciclo, porque compartilham o login gov.br. É ~1h30 mais que a JUCEMG, e a
                // hipótese é a cadeia mais longa: o PDPJ atravessa dois IdPs em série
                // (gov.br → sso.cloud.pje.jus.br → portal), visto no inventário de abas de 05/11.
                'mantem' => '`govbr-manter.mjs` a cada 5 min, no Chrome `govbr-recuperacao`',
                'teto' => 'fixo: ~11h55 (3 medições, 04 a 06/11/2026; faixa 11h26 a 11h59)',
                // Relogin pelo certificado sob o freio (`govbr-manter`, 17/11/2026) e reserva no :97 (19/11).
                'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => [
                    'silencio' => 'Keep-alive parado: `scripts/rpa/govbr-manter-seguro.sh` (o religador do host sobe sozinho em até 2 min).',
                    'processo_parado' => 'Atendente da busca processual parado: o religador do host sobe sozinho em até 2 min. À mão: `docker/rpa/ferramentas/pdpj-atendente.sh` (pausar antes o religador com `/var/lib/rpa-religador/pausa-pdpj` se for parar o processo). Log em `/tmp/pdpj-atendente.log` no `rpa-1`. Reserva: `pdpj-atendente.sh reserva` (pausa `pausa-pdpjreserva`, log `/tmp/pdpj-atendente-reserva.log`).',
                    '*' => 'VNC no display do Chrome `govbr-recuperacao` (painel de sessões, bloco Chromes), login gov.br, depois `login-humano-vnc.sh encadear --rotulo govbr-recuperacao --alvos pdpjprocessos,pdpjseeu`.',
                ],
            ],
            // Cobertura processual do ES (05/11/2026). O TJES fechou os dois caminhos públicos
            // que usamos nos outros PJe: desligou a Consulta Pública (manda ao PDPJ, com gov.br) e
            // pôs verificação humana na porta do login. Então aqui o acervo só existe LOGADO.
            //
            // ⚠️ `teto` é o da INATIVIDADE do PJe (sessão Seam, ~30 min), não o do gov.br: o login
            // é por certificado A1, e é isso que permite o relogin sem humano.
            'pje_tjes' => [
                'nome' => 'PJe TJES · 1º grau (acervo e processos do ES)', 'conta' => 'certificado A1 (PJe Office)',
                'chrome' => 'pje_tjes', 'modo' => 'certificado',
                'sinais' => ['pjetjes'],
                'mantem' => '`node /estado/pje-tjes-manter.mjs` no `rpa-tjes-1` (8 min, pela ponte CDP; relata aqui a cada ciclo)',
                'teto' => 'inatividade do PJe (~30 min); o certificado não impõe teto de janela como o gov.br',
                'religa_sozinho' => false, 'experimental' => true,
                'recuperar' => [
                    // 🔴 O passo humano é a verificação da AWS WAF, não o login: certificado e TOTP
                    // já são automáticos (PJe Office + `pje-2fa-vigia.mjs`). Quem for recuperar
                    // resolve a grade de imagens e sai — não precisa digitar nada.
                    '*' => 'VNC `5907` (display :99 do `oficialdata-rpa-tjes-1`): resolver a verificação humana da AWS WAF em `pje.tjes.jus.br/pje/login.seam`. O piloto clica "Certificado digital", o PJe Office assina, a senha do A1 é digitada de `/estado/a1-senha.txt` e o TOTP é calculado, tudo sem pessoa. Se faltar aquele arquivo, o login para no diálogo "Informe a senha".',
                ],
            ],
            // 🔴 Corrigido em 03/11/2026, e aqui o engano era maior: o CCC não roda no `rpa-1`.
            // Ele vive no par `rpa-humano-ccc` (Chrome do humano, perfil `/estado/sessao/perfil` do
            // volume `rpa-perfil-ccc`) + `rpa-ccc-atendente-central`, que é SIDECAR — compartilha os
            // namespaces de PID e de rede e dirige aquele Chrome por CDP em `127.0.0.1`. `chrome`
            // fica nulo porque o inventário do painel só vê o `/proc` do `rpa-1`
            // (docs/plataforma/rpa/organizacao-da-frota.md §9.3).
            'ccc' => [
                // 19/11/2026: o par sidecar parou em 10/11; o atendente passou para o `rpa-1`, lease na
                // instância `govbr-recuperacao` (:90) pelo serviço de sessões, clique automático do Permitir.
                'nome' => 'CCC · inscrição estadual (SVRS)', 'conta' => 'gov.br', 'chrome' => 'govbr_recuperacao', 'modo' => 'encadeado_govbr',
                // 06/12/2026: só o atendente; o sinal `ccc` do keep-alive saiu (ver `JuntasSessaoVigia::FORA_DA_VIGILANCIA`).
                'sinais' => ['ccc_atendente'],
                'mantem' => '`ccc-atendente` no `rpa-1` (`CCC_SESSAO_CENTRAL=1`, instância `govbr-recuperacao`)', 'teto' => null,
                'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => [
                    'processo_parado' => 'Atendente parado: o religador do host sobe `docker/rpa/ferramentas/ccc-atendente.sh` em até 10 min; se parar com `CCC_SESSAO_NAO_VALIDADA`, a sessão gov.br do :90 caiu (relogin pelo certificado ou VNC).',
                    // 🔴 Medido em 05/11/2026: a queda mais comum do CCC NÃO é logout nem teto, e sim
                    // a conexão CDP caindo — `sessoes.mjs` então grava a pausa humana de propósito
                    // (sem ela, nasceria um diálogo Permitir a cada 2 min). Mandar o operador refazer
                    // o login gov.br nesse caso é desperdício: o Chrome e a sessão seguem de pé.
                    // `falha_tecnica` é o motivo que o vigia produz para esse estado, e cai aqui.
                    '*' => 'Conferir ANTES a pausa humana `/estado/infra-sessoes/estado/ccc-humano/intervencao-humana.json` no `rpa-ccc-atendente-central`. Se ela existir, o que caiu foi o acesso do robô, não a sessão: `docker exec -u www-data rpa-ccc-atendente-central node /estado/infra-sessoes/infra/cli.mjs /estado/infra-sessoes/catalogo.json ccc-humano retomar-humano` (a ordem dos argumentos é catálogo, instância, ação; sem o catálogo a CLI recusa) e UM clique em Permitir no VNC do display :94, nessa ordem, porque a pausa bloqueia o `adquirir` antes de conectar e o diálogo não nasce enquanto ela estiver lá. Só se a pausa não existir é que se faz login gov.br no Chrome do `rpa-humano-ccc` (display :94). NÃO é o Chrome do eproc. Nos dois casos, conferir depois o atendente sidecar (`rpa-ccc-atendente-central`), que lê o `DevToolsActivePort` do mesmo perfil.',
                ],
            ],
            // 🔴 Chrome trocado em 04/11/2026: de `eproc_processos` (:92, compartilhado com o SIGEF
            // e preso à porta de automação) para `tjto_humano` (:96, sem a porta). O atendente foi
            // portado para o CDP consentido; o perfil vigente é o do `TJTO_PERFIL` no
            // `tjto-atendente.sh`. Logar no navegador errado era o engano que esta ficha evita.
            'tjto' => [
                'nome' => 'TJTO eproc (1º e 2º grau)', 'conta' => 'gov.br', 'chrome' => 'tjto_humano', 'modo' => 'atendente',
                'sinais' => ['tjto_atendente', 'tjto_1g', 'tjto_2g'],
                'mantem' => '`tjto-atendente.mjs` (batimento até 360 s), por WebSocket consentido. Reloga só quando chega um pedido (15/12/2026): sessão caída sem pedido é normal', 'teto' => null,
                'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => [
                    'processo_parado' => 'O religador do host sobe sozinho em até 2 min se o Chrome do TJTO estiver vivo. À mão: `docker/rpa/ferramentas/tjto-atendente.sh`. Primeira conexão de cada processo pede um clique em "Permitir" no VNC do :96; falha de consentimento espaça as tentativas em 5 min.',
                    '*' => 'Grau sem acesso: gov.br caído no Chrome `tjto_humano` (:96). Abrir VNC nele e entrar pelo gov.br nos dois graus; não usar o Chrome do eproc, que é do SIGEF.',
                ],
            ],
            'sigef' => [
                'nome' => 'SIGEF (parcelas e detalhes)', 'conta' => 'gov.br', 'chrome' => 'eproc_processos', 'modo' => 'atendente',
                'sinais' => ['sigef_atendente'],
                // 21/11/2026: sessão gov.br do SIGEF dura 1 h; o atendente reloga sob demanda (pedido com
                // SESSAO_EXPIRADA → `sigef-relogar.mjs --uma`, certificado sob o freio, grupo `sigef`).
                'mantem' => '`sigef-atendente.sh` (batimento até 45 s) + relogin sob demanda pelo certificado', 'teto' => 'sessão gov.br de 1 h no SIGEF',
                'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => [
                    'processo_parado' => 'O religador do host sobe sozinho em até 2 min se o Chrome do eproc estiver vivo. À mão: `docker/rpa/ferramentas/sigef-atendente.sh iniciar`. '.self::RELANCAR_EPROC,
                    '*' => 'Conferir `docker/rpa/ferramentas/sigef-atendente.sh status` e o gov.br no Chrome do eproc.',
                ],
            ],
            'eproc_transporte' => [
                'nome' => 'eproc TRF6 2º grau (navegador honesto)', 'conta' => 'sem login', 'chrome' => null, 'modo' => 'atendente',
                'sinais' => ['eproc_transporte'],
                'mantem' => '`eproc-transporte-atendente.mjs` (batimento até 180 s)', 'teto' => null,
                'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => [
                    'processo_parado' => 'O religador do host sobe sozinho em até 2 min. À mão: `docker/rpa/ferramentas/eproc-transporte.sh`.',
                    '*' => 'Conferir `rpa/eproc-transporte/status.json` e o log `/tmp/eproc-transporte.log` no rpa-1.',
                ],
            ],
            'sefaz_mg_cdt' => [
                'nome' => 'CDT da SEFAZ-MG (mTLS com o A1)', 'conta' => 'certificado A1 de sistema', 'chrome' => null, 'modo' => 'sem_navegador',
                'sinais' => [], 'mantem' => 'login por consulta (token de 300 s em cache)', 'teto' => 'token de 300 s',
                'religa_sozinho' => true, 'experimental' => false,
                'recuperar' => ['*' => 'Sem sessão para manter: falha aparece na consulta e na validade do A1.'],
            ],
            // 20/11/2026: todo relogin gov.br pelo certificado (PDPJ, certidões, CCC, MTE, juntas, TJTO)
            // passa pelo 2Captcha; sem saldo, toda queda vira captcha humano no VNC.
            'solver_captcha' => [
                'nome' => 'Solver de captcha (2Captcha)', 'conta' => '2Captcha', 'chrome' => null, 'modo' => 'sem_navegador',
                'sinais' => ['solver_2captcha'], 'mantem' => '`rpa:saldo-solver` de hora em hora (só lê o saldo, grátis)', 'teto' => 'freio de R$ 15/mês no livro do relogin',
                'religa_sozinho' => false, 'experimental' => false,
                'recuperar' => ['*' => 'Recarregar o 2Captcha (conta em reais). Abaixo de R$ 5 o vigia acusa; com saldo, o próximo ciclo de cada atendente reloga sozinho.'],
            ],
            'certificado_a1' => [
                'nome' => 'Certificado A1 de sistema', 'conta' => 'F D D SERVICOS', 'chrome' => null, 'modo' => 'sem_navegador',
                'sinais' => ['certificado_a1'], 'mantem' => '`rpa:juntas-vigiar` lê a validade a cada 10 min', 'teto' => null,
                'religa_sozinho' => false, 'experimental' => false,
                'recuperar' => ['*' => 'Renovar o PFX de sistema e atualizar as cópias (NSS do rpa-1, rpa-onr); nunca enviar PFX ou senha por mensagem.'],
            ],
        ];
    }

    /** Sessão do catálogo que contém o sinal do vigia, ou nula. */
    public static function sessaoDoSinal(string $sinal): ?string
    {
        foreach (self::sessoes() as $chave => $sessao) {
            if (in_array($sinal, $sessao['sinais'], true)) {
                return $chave;
            }
        }

        return null;
    }

    /** Passo de recuperação da sessão para o motivo do vigia; cai no padrão `*`. */
    public static function passo(string $sessao, string $motivo): string
    {
        $recuperar = self::sessoes()[$sessao]['recuperar'] ?? ['*' => 'Sessão fora do catálogo.'];

        return $recuperar[$motivo] ?? $recuperar['*'];
    }
}
