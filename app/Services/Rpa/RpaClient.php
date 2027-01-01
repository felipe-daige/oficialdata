<?php

namespace App\Services\Rpa;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente do container `oficialdata-rpa` (node + chromium).
 *
 * `chromium` e `node` vivem no HOST e o `oficialdata-app-1` não tem nenhum dos dois — daí o
 * container dedicado, e daí esta classe ser a ÚNICA porta do Laravel para ele.
 *
 * 🔴 Nunca retenta sozinho. O container distingue o que é falha técnica (500, retentável) do que
 * exige decisão humana (409: captcha visível, credencial recusada ou incompatível) — e repetir um
 * 409 é literalmente o que aproxima o reCAPTCHA que pararia o produto inteiro.
 */
class RpaClient
{
    /**
     * O disjuntor ouve DAQUI, e não do canário: este é o ponto único por onde toda chamada ao
     * container passa, então a origem é medida na frequência do tráfego que já existe — de graça.
     * 🔴 O default é `new` e não `null`: com `?RpaDisponibilidade $d = null` o container do Laravel
     * NÃO resolve a classe — ele vê o default disponível e passa `null`, e o disjuntor fica surdo
     * sem ninguém perceber (medido). Assim o `new RpaClient` solto também sai com disjuntor vivo.
     */
    public function __construct(private RpaDisponibilidade $disponibilidade = new RpaDisponibilidade) {}

    /** Leituras de pedido já pago: o desfecho delas não mede a origem para pedidos novos. */
    private const ROTAS_ONR_FORA_DO_DISJUNTOR = [
        '/onr/pnb/resultado',
        '/onr/pnb/comprovante',
        // Robôs de matrícula/certidão: só LEEM pedido existente. Tela que mudou ali não diz nada
        // sobre o ONR aceitar Pesquisa Prévia — e o disjuntor dela é o que some com o card de todos.
        '/onr/ridigital/espiar',
        '/onr/certidao/listagem',
        '/onr/certidao/documento',
        '/onr/certidao/medir-pedido',
        '/onr/certidao/preparar',
        '/onr/certidao/pedido',
        '/onr/certidao/do-dia',
        '/onr/certidao/estado',
        '/onr/vm/listagem',
        '/onr/vm/documento',
        '/onr/vm/preparar',
        '/onr/vm/pedido',
        '/onr/ce/preparar',
        '/onr/ce/pedido',
        '/onr/ce/estado',
        '/onr/mr/preparar',
        '/onr/mr/pedido',
        '/onr/mr/estado',
        '/onr/mr/listagem',
        '/onr/ep/preparar',
        '/onr/ep/pedido',
        '/onr/ep/estado',
        '/onr/certidao-tipo/preparar',
        '/onr/certidao-tipo/pedido',
        '/onr/certidao-tipo/estado',
    ];

    /** Conta ONR do pedido em curso; `null` = a conta atual (`rpa.onr.conta`). Ver `paraContaOnr`. */
    private ?string $contaOnr = null;

    /**
     * O cliente para falar com o ONR em nome de UMA conta — a do pedido, não a da config.
     *
     * Cada conta vive no nó onde está a sessão dela: a atual no `rpa.onr.base_url` (nó próprio), as
     * outras no nó principal. Pedido criado antes de uma virada de conta (o 17, lote 889) ainda é
     * lido, conferido e entregue pela conta que o criou — a outra não o enxerga.
     */
    public function paraContaOnr(?string $conta): static
    {
        $clone = clone $this;
        $clone->contaOnr = $conta !== null && $conta !== '' ? $conta : null;

        return $clone;
    }

    /** Códigos que NÃO se retentam. Vieram do container; a lista está espelhada em `src/erros.js`. */
    /**
     * A trava de ato do TJMG, como código.
     *
     * Fora de `CODIGOS_HUMANOS` de propósito: aquela lista é o que o RPA devolve quando a ORIGEM
     * exige uma pessoa (captcha visível, credencial recusada). Esta recusa é nossa e nasce aqui,
     * antes de qualquer chamada — mas o desfecho é o mesmo, e `RpaTjmgProvider::falha()` a trata
     * como `fatal` para o cliente não esperar uma fila de tentativas por uma recusa já decidida.
     */
    public const CODIGO_TJMG_TRAVADO = 'TJMG_PROTOCOLO_TRAVADO';

    public const CODIGOS_HUMANOS = [
        'CAPTCHA_VISIVEL',
        'CREDENCIAL_AUSENTE',
        'CREDENCIAL_INCOMPATIVEL',
        'CREDENCIAL_RECUSADA',
    ];

    /**
     * 🔴 Recusa de "ocupado": o nó atende um pedido por vez e recusa o segundo ANTES de fazer
     * qualquer coisa (sem navegar, sem captcha, sem custo). Não é falha: é fila. `chamar()` espera a
     * vez e repete, até `rpa.ocupado.espera_maxima_segundos` (07/12/2026, depois do caso Caio: três
     * certidões do TJES pedidas juntas faziam a terceira voltar como erro ao cliente).
     *
     * Robô novo que recuse por ocupado entra AQUI; o teste "todo código de ocupado que um robô
     * devolve está na lista" varre `docker/` e fica vermelho se faltar.
     */
    public const CODIGOS_OCUPADO = [
        'TJES_OCUPADO',
        'WAF_OCUPADO',
        'SIGEF_OCUPADO',
        'SESSAO_OCUPADA',
        'VISAO_SC_OCUPADA',
        'OPERACAO_AL_OCUPADA',
        // SEFAZ-PE (23/12/2026): um atendimento por vez no Chrome do SP; o segundo pedido espera a vez.
        'ATENDIMENTO_PE_OCUPADO',
    ];

    /**
     * Estados de MEIO de conversa que a rota devolve de propósito e o chamador sabe continuar.
     *
     * 🔴 Fora do `EstadoLeitura` porque não são leitura: não há veredito ainda. Sem esta lista o
     * `chamar()` rebaixava o `CAPTCHA_PENDENTE` da JUCESP a FALHA, o `JucespProvider` nunca chegava
     * ao CapSolver e toda busca que pedia o código saía como falha permanente — com a aba viva
     * ocupando o teto de 3 do robô (lotes 754/755, 2026-09-24). Por ROTA, e não global: nas demais
     * um estado desconhecido continua sendo resposta que não se provou.
     */
    public const ESTADOS_INTERMEDIARIOS = [
        '/jucesp/socio-empresas' => ['CAPTCHA_PENDENTE'],
        // IPTU de SP (27/11/2026): as duas rotas devolvem o próximo captcha com a aba viva.
        '/sp-iptu/certidao' => ['CAPTCHA_PENDENTE'],
        '/sp-iptu/certidao/captcha' => ['CAPTCHA_PENDENTE'],
        // SIDEB pode confirmar o desfecho pela página oficial sem entregar PDF.
        '/sefaz-sp/certidao' => ['POSITIVA', 'POSITIVA_COM_EFEITO_NEGATIVA'],
        '/sefaz-pe/certidao' => ['IRREGULARIDADES_SEM_PDF'],
        // O ONR só deixa baixar a visualização por 24 h; vencido o prazo sem cópia guardada, é desfecho, não falha.
        '/onr/vm/documento' => ['EXPIRADO'],
        '/onr/vm/pedido' => ['PROTOCOLADO', 'JA_EXISTE', 'JA_EXISTE_NA_ORIGEM', 'AMBIGUO',
            'SEM_SALDO', 'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO', 'CAPTCHA_NECESSARIO',
            'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE',
            // Recusa SEM ato provada pelo nó (2026-10-15): o serviço tenta de novo ou dá o motivo.
            'CAPTCHA_RECUSADO', 'NAO_PROTOCOLADO', 'RECUSADO_ORIGEM',
            // Sem autorização da produção (AutorizacaoAtoPago, 2026-10-20): recusa antes do ato.
            'NAO_AUTORIZADO'],
        '/onr/certidao/pedido' => ['PROTOCOLADO', 'JA_EXISTE', 'JA_EXISTE_NA_ORIGEM', 'AMBIGUO', 'NAO_ENVIADO',
            'SEM_SALDO', 'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO', 'CREDITO_INDISPONIVEL',
            'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE', 'NAO_AUTORIZADO'],
        '/onr/certidao/estado' => ['AUSENTE', 'AMBIGUO', 'PROTOCOLADO', 'JA_EXISTE'],
        // Cadeia dominial (tipo 18, BETA): docs/provedores/onr/cadeia-dominial.md.
        '/onr/cadeia/preparar' => ['TIPO_INDISPONIVEL'],
        '/onr/cadeia/pedido' => ['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO', 'CHAVE_DIVERGENTE', 'PROTOCOLO_DESLIGADO',
            'TIPO_INDISPONIVEL', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'PEDIDO_INVALIDO', 'NAO_AUTORIZADO'],
        '/onr/cadeia/carrinho' => ['ORCADO', 'AGUARDANDO_CARTORIO', 'CANCELADO', 'DESCONHECIDO'],
        '/onr/cadeia/quitar' => ['QUITADO', 'RECUSADO_SEM_ATO', 'NAO_PRONTO', 'AMBIGUO', 'CHAVE_DIVERGENTE',
            'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'NAO_AUTORIZADO'],
        // Pesquisa qualificada (F2): sem isto o `EstadoLeitura::de` apagaria o desfecho do ato pago.
        '/onr/ce/pedido' => ['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'ACIMA_DO_TETO',
            'SALDO_INSUFICIENTE', 'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE', 'NAO_AUTORIZADO', 'ABANDONADO'],
        '/onr/ce/estado' => ['AUSENTE', 'AMBIGUO', 'PROTOCOLADO', 'JA_EXISTE', 'NAO_ENVIADO'],
        '/onr/mr/preparar' => ['CIDADE_INDISPONIVEL', 'CARTORIO_INDISPONIVEL', 'PEDIDO_INVALIDO'],
        '/onr/mr/pedido' => ['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'ACIMA_DO_TETO', 'SALDO_INSUFICIENTE',
            'PROTOCOLO_DESLIGADO', 'NAO_AUTORIZADO', 'CHAVE_DIVERGENTE', 'PEDIDO_INVALIDO', 'ABANDONADO'],
        '/onr/mr/estado' => ['AUSENTE', 'AMBIGUO', 'PROTOCOLADO', 'NAO_ENVIADO'],
        '/onr/ep/preparar' => ['CIDADE_INDISPONIVEL', 'CARTORIO_INDISPONIVEL', 'DADOS_RECUSADOS', 'PEDIDO_INVALIDO'],
        '/onr/ep/pedido' => ['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'ACIMA_DO_TETO', 'PROTOCOLO_DESLIGADO',
            'NAO_AUTORIZADO', 'CHAVE_DIVERGENTE', 'PEDIDO_INVALIDO', 'ABANDONADO'],
        '/onr/ep/estado' => ['AUSENTE', 'AMBIGUO', 'PROTOCOLADO', 'NAO_ENVIADO'],
        // Certidões por tipo (robô de 01/12/2026): os desfechos que não são falha.
        '/onr/certidao-tipo/preparar' => ['TIPO_INDISPONIVEL', 'DADOS_RECUSADOS', 'PEDIDO_INVALIDO'],
        '/onr/certidao-tipo/pedido' => ['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO',
            'SEM_SALDO', 'CREDITO_INDISPONIVEL', 'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE', 'NAO_AUTORIZADO',
            'ABANDONADO', 'MODO_DIVERGENTE', 'TIPO_INDISPONIVEL', 'DADOS_RECUSADOS', 'PAR_NAO_MEDIDO'],
        '/onr/certidao-tipo/estado' => ['AUSENTE', 'AMBIGUO', 'PROTOCOLADO', 'JA_EXISTE', 'CHAVE_DIVERGENTE', 'PEDIDO_INVALIDO'],
    ];

    public function configurado(): bool
    {
        return is_string(config('rpa.token')) && config('rpa.token') !== '';
    }

    /** @return array<string, mixed> */
    public function saude(): array
    {
        return $this->chamar('get', '/saude');
    }

    /** @return array<string, mixed> */
    public function sessao(): array
    {
        return $this->chamar('get', '/onr/sessao');
    }

    /**
     * Abre ou renova a sessão do portal.
     *
     * 🔴 Custa um LOGIN — e login é a parte cara e frágil (é onde o captcha pode aparecer). Não
     * chame em laço, não chame "por garantia": o container já renova sozinho, de forma proativa.
     */
    public function abrirSessao(bool $forcar = false): array
    {
        return $this->chamar('post', '/onr/sessao', ['forcar' => $forcar]);
    }

    /**
     * Importa a sessão que um HUMANO abriu num navegador de verdade.
     *
     * 🔴 É o único caminho para protocolar pedido hoje: medido em 2026-08-19, com
     * `autenticacaoVia: EmailSenha` o backend do PNB concede 12 permissões — todas de leitura e
     * pagamento, **nenhuma de criar pesquisa**. Não é a tela escondendo botão; é o servidor não
     * concedendo. Pedir exige certificado, IDRC, gov.br ou e-Not.
     *
     * @param  string  $cabecalhoCookie  o cabeçalho `Cookie` inteiro, copiado do navegador
     */
    public function importarSessao(string $cabecalhoCookie): array
    {
        return $this->chamar('post', '/onr/sessao/importar', ['cookie' => $cabecalhoCookie]);
    }

    /**
     * Empurra a janela da sessão sem gastar um login.
     *
     * A validade do RI Digital é de 4 h e ROLANTE (medido 2026-08-19): cada requisição autenticada
     * renova. Manter viva é barato e, principalmente, **mais seguro que relogar** — login é onde o
     * captcha aparece, e captcha para o produto.
     */
    public function manterSessao(): array
    {
        return $this->chamar('post', '/onr/sessao/manter');
    }

    /**
     * F0 dos robôs de matrícula/certidão: o nó abre "Meus pedidos" — ou, com `$idPedido`, o DETALHE
     * daquele pedido de certidão, onde ficam os anexos que a listagem não mostra — e grava HTML +
     * tabelas REDIGIDOS em `storage/app/private/rpa/ridigital/espiar/`. Leitura, R$ 0. O nó só aceita
     * IDPedido de 6 a 10 dígitos, e só na certidão; vazio ou nulo = a listagem. Com `$formulario`
     * (`Default.aspx` ou `frm*.aspx`, com no máximo `?UF=<n>` ou `?from=menu&digital=1`), lê por GET
     * uma tela do PEDIDO de certidão e grava também o mapa dos controles — medição da F4, sem enviar
     * formulário.
     *
     * @return array<string, mixed>
     */
    public function riEspiar(string $servico, ?string $idPedido = null, ?string $formulario = null): array
    {
        return $this->chamar('post', '/onr/ridigital/espiar', array_filter([
            'servico' => $servico,
            'id_pedido' => $idPedido,
            'formulario' => $formulario,
        ]), 90);
    }

    /**
     * "Meus pedidos" de CERTIDÃO do RI Digital pela conta do nó `rpa-onr`, com TODOS os anexos de
     * cada pedido — a certidão e o recibo do cartório chegam juntos, e a ordem na tela não diz qual
     * é qual. Com `$protocolo`, só o pedido dele. Leitura: não protocola, não gasta.
     *
     * @return array<string, mixed>
     */
    public function riCertidaoListagem(?string $protocolo = null): array
    {
        return $this->chamar('post', '/onr/certidao/listagem', array_filter(['protocolo' => $protocolo]),
            (int) config('rpa.onr.ri_listagem_timeout', 90));
    }

    /**
     * Baixa UM anexo do pedido pelo id para o volume compartilhado e diz se ele PROVA ser a
     * certidão. `arquivo` volta relativo ao disco `local`. Leitura: não gasta.
     *
     * @return array<string, mixed>
     */
    public function riCertidaoDocumento(string $protocolo, string $anexoId): array
    {
        return $this->chamar('post', '/onr/certidao/documento', ['protocolo' => $protocolo, 'anexo_id' => $anexoId],
            (int) config('rpa.onr.ri_certidao_documento_timeout', 150));
    }

    /** Leitura gratuita da grade VM da conta PJ. */
    /**
     * MEDIÇÃO do assistente de pedido de certidão (F4): o nó anda pelos `$passos` do
     * `Formulario.aspx` — cada um `['botao' => name]` ou `['evento' => __EVENTTARGET]`, com
     * `campos` — e grava cada tela redigida em `storage/app/private/rpa/ridigital/medir-pedido/`.
     * R$ 0 por construção: o nó recusa botão, evento ou campo que possa gastar antes de navegar.
     *
     * @param  list<array<string, mixed>>  $passos
     * @return array<string, mixed>
     */
    public function riCertidaoMedirPedido(array $passos): array
    {
        return $this->chamar('post', '/onr/certidao/medir-pedido', ['passos' => $passos], 150);
    }

    public function riVmListagem(?string $protocolo = null, ?string $desde = null, ?string $ate = null): array
    {
        return $this->chamar('post', '/onr/vm/listagem', array_filter(['protocolo' => $protocolo, 'desde' => $desde, 'ate' => $ate]),
            (int) config('rpa.onr.ri_listagem_timeout', 90));
    }

    /** Download gratuito de documento de pedido existente. */
    public function riVmDocumento(string $protocolo, string $anexoId): array
    {
        return $this->chamar('post', '/onr/vm/documento', ['protocolo' => $protocolo, 'anexo_id' => $anexoId],
            (int) config('rpa.onr.ri_documento_timeout', 240));
    }

    public function riVmPreparar(array $imovel): array
    {
        return $this->chamar('post', '/onr/vm/preparar', $imovel, 180);
    }

    /**
     * Pedido próprio da certidão (F4), parte GRATUITA: o nó anda o assistente do RI Digital até a
     * confirmação e devolve `emolumento`, `saldo`, `cns`, `credito_disponivel` e `pedido_permitido`.
     *
     * @param  array{uf: string, municipio: string, cartorio: string|int, matricula: string}  $imovel
     * @return array<string, mixed>
     */
    public function riCertidaoPreparar(array $imovel): array
    {
        return $this->chamar('post', '/onr/certidao/preparar', $imovel, 180);
    }

    /** Ato pago e não idempotente da certidão. Chave e intenção precisam existir ANTES desta chamada. */
    public function riCertidaoPedido(array $pedido): array
    {
        if (! config('consultas.registradores.direta.protocolo.certidao', false)) {
            return ['estado' => 'PROTOCOLO_DESLIGADO'];
        }

        return $this->chamar('post', '/onr/certidao/pedido', $pedido, 300);
    }

    /** Cadeia dominial: anda o formulário até a confirmação e diz se o cartório oferece o tipo 18. Não pede. */
    public function riCadeiaPreparar(array $imovel): array
    {
        return $this->chamar('post', '/onr/cadeia/preparar', $imovel, 180);
    }

    /** Pedido a R$ 0, não idempotente no portal: chave, intenção e `AutorizacaoAtoPago` ANTES desta chamada. */
    public function riCadeiaPedido(array $pedido): array
    {
        if (! \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::habilitada()) {
            return ['estado' => 'PROTOCOLO_DESLIGADO'];
        }

        return $this->chamar('post', '/onr/cadeia/pedido', $pedido, 300);
    }

    /** Lê o orçamento no carrinho (só "Gerar Pagamento", que não debita). */
    public function riCadeiaCarrinho(array $pedido): array
    {
        return $this->chamar('post', '/onr/cadeia/carrinho', $pedido, 240);
    }

    /** 🔴 O ato que DEBITA a conta ONR. Só com `AutorizacaoAtoPago` (rota `cadeia-quitar`) até o valor aprovado. */
    public function riCadeiaQuitar(array $pedido): array
    {
        if (! \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::habilitada()) {
            return ['estado' => 'PROTOCOLO_DESLIGADO'];
        }

        return $this->chamar('post', '/onr/cadeia/quitar', $pedido, 360);
    }

    /**
     * Pesquisa qualificada, parte GRATUITA: cota os cartórios (ordinais da cidade) e devolve `total`,
     * `saldo`, `cartorios[]` e `pedido_permitido`. Nada que cobre é enviado (o nó aborta na rede).
     *
     * @param  array{uf: string, municipio: string, cartorios: list<string>}  $pedido
     * @return array<string, mixed>
     */
    /** e-Protocolo: página 1, título e confirmação com a prenotação (R$ 0; cria o rascunho no ONR). */
    public function riEpPreparar(array $pedido): array
    {
        return $this->chamar('post', '/onr/ep/preparar', $pedido, 260);
    }

    /** 🔴 O ato que DEBITA a prenotação. Chave, fase durável e `AutorizacaoAtoPago` (rota `ep-pedido`) ANTES. */
    public function riEpPedido(array $pedido): array
    {
        if (! config('consultas.registradores.eprotocolo.habilitado', false)) {
            return ['estado' => 'PROTOCOLO_DESLIGADO'];
        }

        return $this->chamar('post', '/onr/ep/pedido', $pedido, 380);
    }

    public function riEpEstado(string $chave): array
    {
        return $this->chamar('post', '/onr/ep/estado', ['chave_idempotencia' => $chave], 30);
    }

    /** e-Protocolo depois do protocolo: a listagem do ONR filtrada pelo número, R$ 0, só leitura. */
    public function riEpListagem(?string $protocolo = null): array
    {
        return $this->chamar('post', '/onr/ep/listagem', ['protocolo' => $protocolo], 120);
    }

    /** Monitor registral: até a confirmação, R$ 0. */
    public function riMrPreparar(array $pedido): array
    {
        return $this->chamar('post', '/onr/mr/preparar', $pedido, 120);
    }

    /** 🔴 O ato que DEBITA o monitor. Chave, fase durável e `AutorizacaoAtoPago` (rota `mr-pedido`) ANTES. */
    public function riMrPedido(array $pedido): array
    {
        if (! config('consultas.registradores.monitor.habilitado', false)) {
            return ['estado' => 'PROTOCOLO_DESLIGADO'];
        }

        return $this->chamar('post', '/onr/mr/pedido', $pedido, 240);
    }

    public function riMrEstado(string $chave): array
    {
        return $this->chamar('post', '/onr/mr/estado', ['chave_idempotencia' => $chave], 30);
    }

    /** Listagem do monitor (R$ 0), filtrada pelo protocolo. */
    public function riMrListagem(?string $protocolo = null): array
    {
        return $this->chamar('post', '/onr/mr/listagem', ['protocolo' => $protocolo], 120);
    }

    public function riCePreparar(array $pedido): array
    {
        return $this->chamar('post', '/onr/ce/preparar', $pedido, 120);
    }

    /** 🔴 O ato que DEBITA. Chave, intenção e `AutorizacaoAtoPago` (rota `ce-pedido`) ANTES desta chamada. */
    public function riCePedido(array $pedido): array
    {
        if (! config('consultas.registradores.qualificada.habilitado', false)) {
            return ['estado' => 'PROTOCOLO_DESLIGADO'];
        }

        return $this->chamar('post', '/onr/ce/pedido', $pedido, 300);
    }

    /**
     * Certidão do RI por tipo, parte GRATUITA: anda até a confirmação e diz `modo` (tabelado | orcamento),
     * `emolumento`, `prazo`, `saldo`. `TIPO_INDISPONIVEL` e `DADOS_RECUSADOS` são respostas, não falhas.
     *
     * @return array<string, mixed>
     */
    public function riCertidaoTipoPreparar(array $pedido): array
    {
        return $this->chamar('post', '/onr/certidao-tipo/preparar', $pedido, 120);
    }

    /** 🔴 O ato que DEBITA (tabelado). Chave, intenção e `AutorizacaoAtoPago` (rota `certidao-tipo`) ANTES. */
    public function riCertidaoTipoPedido(array $pedido): array
    {
        if (! config('consultas.registradores.certidoes_tipo.habilitado', false)) {
            return ['estado' => 'PROTOCOLO_DESLIGADO'];
        }

        return $this->chamar('post', '/onr/certidao-tipo/pedido', $pedido, 300);
    }

    /** Intenção durável da certidão por tipo: só lê. `AUSENTE` sozinho não prova ausência de ato. */
    public function riCertidaoTipoEstado(string $chave): array
    {
        return $this->chamar('post', '/onr/certidao-tipo/estado', ['chave_idempotencia' => $chave], 30);
    }

    /** Intenção durável da qualificada, por chave: só lê, nunca pede. `AUSENTE` sozinho não prova ausência de ato. */
    public function riCeEstado(string $chave): array
    {
        return $this->chamar('post', '/onr/ce/estado', ['chave_idempotencia' => $chave], 30);
    }

    /** Pesquisa qualificada depois do envio: a listagem do ONR filtrada pelo protocolo, R$ 0, só leitura. */
    public function riCeListagem(?string $protocolo = null): array
    {
        return $this->chamar('post', '/onr/ce/listagem', ['protocolo' => $protocolo], 120);
    }

    /** Intenção durável do MESMO ato, por chave; não abre navegador nem faz pedido. */
    public function riCertidaoEstado(string $chave): array
    {
        return $this->chamar('post', '/onr/certidao/estado', ['chave_idempotencia' => $chave], 30);
    }

    /**
     * Protocolos de certidão do dia `$dia` (AAAAMMDD, padrão: hoje em São Paulo) na serventia `$cns`,
     * pela listagem — leitura que reconcilia pedido próprio ambíguo. Não protocola, não gasta.
     *
     * @return array<string, mixed>
     */
    public function riCertidaoDoDia(string $cns, ?string $dia = null): array
    {
        return $this->chamar('post', '/onr/certidao/do-dia', array_filter(['cns' => $cns, 'dia' => $dia]), 90);
    }

    /** Ato não idempotente no portal. Chave e intenção precisam existir ANTES desta chamada. */
    public function riVmPedido(array $pedido): array
    {
        if (! config('consultas.registradores.direta.protocolo.matricula', false)) {
            return ['estado' => 'PROTOCOLO_DESLIGADO'];
        }

        return $this->chamar('post', '/onr/vm/pedido', $pedido, 300);
    }

    /** Cookies de login humano, nunca senha gov.br. Porta CDP sempre local ao container RPA. */
    public function importarSessaoEproc(string $tribunal, ?array $cookies = null, ?int $porta = null): array
    {
        return $this->chamar('post', '/tjsp-eproc/sessao/importar', array_filter([
            'tribunal' => $tribunal,
            'cookies' => $cookies,
            'porta' => $porta,
        ], fn ($valor) => $valor !== null), 45);
    }

    /** Toque HTTP sem login, protocolo ou cobrança. Janela rolante declarada pelo portal. */
    public function manterSessaoEproc(string $tribunal): array
    {
        return $this->chamar('post', '/tjsp-eproc/sessao/manter', ['tribunal' => $tribunal], 30);
    }

    /**
     * Protocola a certidão de verdade — ATO JURÍDICO em nome do consultado, nunca gratuito nem
     * idempotente. Timeout maior que os outros (GET do formulário + POST do envio, sequencial).
     *
     * 🔴 A resposta NÃO traz um veredito de sucesso/erro — ver `docker/rpa/src/tjsp-eproc/login.js`.
     * Vêm `respostaOrigem`/`amostraResposta` crus, e quem classifica é o `EprocCertidoesProvider`
     * (contrato medido no envio real #7, 2026-09-29).
     */
    public function protocolarEproc(string $tribunal, array $campos): array
    {
        return $this->chamar('post', '/tjsp-eproc/protocolar', ['tribunal' => $tribunal, 'campos' => $campos], 45);
    }

    /**
     * DUC da Prefeitura de SP: só reporta se o e-CNPJ está pronto no container — não abre
     * navegador nem toca no portal. Ver `docs/provedores/prefeitura-sp/duc-prefeitura-sp.md`.
     *
     * @return array<string, mixed>
     */
    public function ducSessao(): array
    {
        return $this->chamar('get', '/duc/sessao');
    }

    /**
     * Abre (ou reaproveita, do jar em `/estado/duc/`) a sessão do DUC pelo certificado no SenhaWeb.
     *
     * 🔴 Login novo custa ~97 s e é o que o WAF da Prodam-SP conta: ~6 logins em 20 min fecharam o
     * IP em 2026-09-14. `forcar` descarta a sessão viva — não usar "por garantia".
     *
     * @return array<string, mixed>
     */
    public function ducAbrirSessao(bool $forcar = false): array
    {
        return $this->chamar('post', '/duc/sessao', ['forcar' => $forcar]);
    }

    /** Toque na sessão do DUC sem gastar login. @return array<string, mixed> */
    public function ducManterSessao(): array
    {
        return $this->chamar('post', '/duc/sessao/manter');
    }

    /**
     * Leitura do `frm014` de um imóvel pelo SQL (11 dígitos). Só lê — não emite nem gasta taxa.
     *
     * @return array<string, mixed>
     */
    public function ducDebitosImovel(string $sql): array
    {
        return $this->chamar('post', '/duc/imovel/debitos', ['sql' => $sql]);
    }

    /**
     * O imóvel na Central de Certidões do DUC (postback do `btnOkSQL`) — onde nascem os botões da
     * certidão imobiliária. Só lê: nenhum Emitir/Solicitar é clicado.
     *
     * @return array<string, mixed>
     */
    public function ducImovelNaCentral(string $sql): array
    {
        return $this->chamar('post', '/duc/imovel/central', ['sql' => $sql]);
    }

    /**
     * Canário: valida a FORMA do retorno, nunca o valor. R$ 0 por corrida — não loga, não protocola.
     *
     * @return array<string, mixed>
     */
    public function canario(): array
    {
        return $this->chamar('post', '/onr/canario');
    }

    /**
     * JUCER — etapa 1 do login: abre a tela do Login Único e devolve a URL exata dela.
     *
     * Grátis: não protocola, não gera guia, não gasta emolumento. A URL importa porque carrega um
     * `authorization_id` EFÊMERO, e o token do hCaptcha só vale para aquela tela — por isso o
     * captcha é resolvido entre esta chamada e a próxima, nunca antes.
     *
     * @return array<string, mixed>
     */
    /**
     * CND Federal (RFB/PGFN) emitida direto na Receita — R$ 0 de provedor.
     *
     * 🔴 **É a chamada mais LENTA do contêiner: pode levar dezenas de minutos.** O captcha da
     * origem aprova ~1 de cada 19 tentativas, e o `$teto` é quantas o robô fará antes de desistir.
     * Só chame de dentro de um JOB — de um request web isso estoura qualquer timeout.
     *
     * `$teto` alto não é abuso: a origem publica que tolera 500 req/s da mesma origem (texto no
     * login do e-CAC), e uma tentativa por minuto fica quatro ordens de grandeza abaixo disso.
     *
     * Resposta em sucesso: `{estado: 'SUCESSO', pdf: <base64>, bytes, tentativas}`.
     * Em falha: `{estado: 'FALHA', codigo, tentativas}` — `023` significa "não passei no captcha",
     * **nunca** um veredito sobre o contribuinte.
     *
     * @return array<string, mixed>
     */
    public function cndFederalEmitir(
        string $ni,
        string $tipo = 'PJ',
        ?string $nascimento = null,
        int $teto = 40,
        ?string $afericao = null,
    ): array {
        // 🔴 Timeout próprio, e não o `rpa.timeout` de 180 s: esta chamada é uma sequência de
        // tentativas contra captcha, não a leitura de uma página. Com o padrão ela morria no meio e
        // a fonte devolvia `retry` por relógio nosso, não por recusa da origem.
        //
        // 🔴 O número é o ORÇAMENTO DO CLIENTE, não o do robô — ver `config/rpa.php`.
        $timeout = (int) config('rpa.cnd_federal.timeout', 20);

        // 🔴 A folga (o que reservamos para o robô fechar o corpo e a resposta voltar pelo túnel)
        // é PROPORCIONAL, não fixa. Os 30 s constantes foram dimensionados para uma chamada de
        // 540 s, onde valiam 5,5 %; num orçamento de 20 s eles comeriam o orçamento INTEIRO e
        // `max(...)` devolveria o piso, desligando a trava de relógio justamente onde ela mais
        // importa. Um quarto do total mantém a mesma proporção em qualquer tamanho e continua
        // dando exatamente 30 s no antigo 540 — o valor que a suíte já fixa.
        $folga = min(30, max(3, intdiv($timeout, 4)));

        return $this->chamar('post', '/cnd-federal/emitir', array_filter([
            'ni' => $ni,
            // `PJ` · `PF` · `OBRA`. A terceira é a Certidão de Regularidade Fiscal de Obra (CNO),
            // que sai da MESMA SPA pela rota `#/home/cno` — mesmo host, mesmo captcha, mesma fila,
            // e por isso a mesma rota do contêiner. Ver `CndObraFonte`.
            'tipo' => $tipo,
            'nascimento' => $nascimento,
            // Só a obra usa: 3 dígitos, obrigatórios no formulário da origem (`000` para quem não
            // tem aferição própria). Vai como string para o zero à esquerda sobreviver ao JSON.
            'afericao' => $afericao,
            'teto' => $teto,
            // 🔴 O robô para pelo RELÓGIO, não pela contagem — as voltas dele não custam igual
            // (~55 s no caminho comum, ~200 s quando a origem devolve `105` e a espera longa é o
            // remédio). `teto` virou trava de segurança; quem decide quantas voltas cabem é isto.
            //
            // 🔴 Derivado do MESMO `$timeout` do HTTP, e é por isso que mora aqui e não em
            // `Fonte::params()`: threading por params deixaria dois donos do número, livres para
            // divergir. Se o relógio do cliente vencer antes de o robô devolver, a fonte cai em
            // `retry` SEM código da origem — indistinguível de recusa, que é o buraco do lote 555.
            //
            'orcamento_ms' => max($timeout - $folga, 5) * 1000,
        ], static fn ($v) => $v !== null), $timeout);
    }

    /**
     * Certidão do MPSP (cível/criminal) — pedido no Atendimento ao Cidadão, sem login.
     *
     * O `captchaToken` é resolvido pelo Laravel (`RecaptchaV2Cascata`) e vai PRONTO: o robô não
     * conhece solver, pelo mesmo desenho do TJMG. Timeout próprio porque o fluxo tem três telas e
     * um desafio de borda que às vezes exige recarga — o padrão de leitura de página não cobre.
     *
     * @param  'Civil'|'Criminal'  $tipoCertidao
     * @param  'PF'|'PJ'  $tipoPessoa
     */
    public function mpspCertidao(
        string $tipoCertidao,
        string $tipoPessoa,
        string $nome,
        string $documento,
        string $captchaToken,
        ?string $nascimento = null,
        ?string $nomeMae = null,
    ): array {
        return $this->chamar('post', '/mpsp/certidao', array_filter([
            'tipo_certidao' => $tipoCertidao,
            'tipo_pessoa' => $tipoPessoa,
            'nome' => $nome,
            'documento' => $documento,
            'captcha_token' => $captchaToken,
            'nascimento' => $nascimento,
            'nome_mae' => $nomeMae,
        ], static fn ($v) => $v !== null && $v !== ''), (int) config('rpa.mpsp.timeout', 180));
    }

    /** Relação SIGEF em nó delta dedicado; sem fallback para o nó das sessões. */
    public function sigefParcelasConsultar(string $documento, int $pagina = 1): array
    {
        return $this->chamar('post', '/sigef/parcelas/consultar', [
            'documento' => $documento,
            'pagina' => $pagina,
        ], (int) config('sigef.timeout', 180));
    }

    public function sigefDetalhesParcela(string $codigoParcela): array
    {
        return $this->chamar('post', '/sigef/parcelas/detalhes', [
            'codigo_parcela' => $codigoParcela,
        ], (int) config('sigef.timeout', 180));
    }

    /**
     * CRF FGTS direto na CAIXA: situação do empregador e, se REGULAR, o certificado em PDF.
     *
     * Devolve `{estado, situacao, frase, inscricao, razao_social, certificado?, arquivo?, texto}`.
     * `situacao` ∈ `REGULAR` · `NAO_VERIFICADA` · `IRREGULAR`; o robô não decide veredito, quem
     * decide é `RpaCrfFgtsProvider` → `CrfFgtsFonte`. Timeout próprio: sobe um Chrome por consulta,
     * atrás de proxy, e o fluxo tem três telas (10–18 s medidos em 2026-09-28).
     */
    public function crfFgtsConsultar(string $documento): array
    {
        return $this->chamar('post', '/crf-fgts/consultar', [
            'documento' => $documento,
        ], (int) config('rpa.crf_fgts.timeout', 90));
    }

    /**
     * Consulta processual pública do TJPA (Consulta Unificada), pelo nó próprio `rpa-tjpa`. Leitura
     * pura (R$ 0 de origem): por número devolve a ficha, por CPF/CNPJ a 1ª página da relação com o
     * total. O nó faz retry de IP residencial até o F5 soltar um 200 — por isso o timeout é largo.
     * Devolve `{estado, tipo?, tentativas?, bruto?, codigo?}`.
     */
    public function tjpaProcessosConsultar(string $numero, string $documento): array
    {
        return $this->chamar('post', '/tjpa-processos/consultar', [
            'numero' => $numero,
            'documento' => $documento,
        ], (int) config('rpa.tjpa_processos.timeout', 300));
    }

    /**
     * Situação cadastral de CPF direto na Receita, pelo nó `rpa-cadastro-pf`. One-shot: uma chamada
     * abre o navegador, resolve o hCaptcha na aba e lê o resultado. Devolve
     * `{estado, situacao?, nome?, cpf?, data_nascimento?, data_inscricao?, ano_obito?, codigo_controle?, arquivo?, codigo?, mensagem?}`.
     */
    public function cadastroPfConsultar(string $cpf, string $nascimento): array
    {
        return $this->chamar('post', '/cadastro-pf/consultar', [
            'cpf' => preg_replace('/\D/', '', $cpf),
            'nascimento' => preg_replace('/\D/', '', $nascimento),
        ], (int) config('rpa.cadastro_pf.timeout', 180));
    }

    /**
     * Certidão Unificada da Justiça Federal (CJF), cível ou criminal — sem login, sem captcha pago.
     *
     * O `email` é o endereço DE SISTEMA do pedido (`EmailPedidoCertidao::gerar()`), nunca o do
     * cliente: quando a certidão não sai na hora, é por ele que o PDF tardio casa de volta.
     * Devolve `{estado, pdf, arquivo?, texto?, orgaos_pedidos, orgaos_emitidos, tentativas}`.
     *
     * `$orgaos` + `$anexarA` são a RECONSULTA das regiões que faltaram: pede só elas e junta o PDF
     * novo ao que o cliente já tem (caminho relativo a `storage/app`), devolvendo UM documento.
     *
     * @param  'CIV'|'CRIM'|'ELE'  $tipo
     * @param  list<string>  $orgaos  siglas da API (`TRF-3`…); vazio = todas as disponíveis
     */
    public function cjfCertidao(
        string $tipo,
        string $documento,
        string $email,
        ?string $nomeSocial = null,
        array $orgaos = [],
        ?string $anexarA = null,
    ): array {
        return $this->chamar('post', '/cjf/certidao', array_filter([
            'tipo' => $tipo,
            'documento' => $documento,
            'email' => $email,
            'nome_social' => $nomeSocial,
            'orgaos' => array_values($orgaos),
            'anexar_a' => $anexarA,
        ], static fn ($v) => $v !== null && $v !== '' && $v !== []), (int) config('rpa.cjf.timeout', 120));
    }

    /**
     * Várias certidões unificadas do MESMO documento de uma vez (`[{tipo, email}]`), em paralelo na
     * mesma página do robô. Medido em 2026-09-28: 3 tipos em ~10–14 s contra ~35 s em sequência.
     * Devolve `{estado, resultados: {CIV: {...}, CRIM: {...}}}` — cada tipo com o próprio desfecho.
     *
     * @param  list<array{tipo: string, email: string}>  $pedidos
     */
    public function cjfCertidoes(string $documento, array $pedidos): array
    {
        return $this->chamar('post', '/cjf/certidao', [
            'documento' => $documento,
            'pedidos' => array_values($pedidos),
        ], (int) config('rpa.cjf.timeout', 120));
    }

    /**
     * Certidão Negativa do MPF (Sala de Atendimento ao Cidadão), PF ou PJ, sem login.
     *
     * Devolve `{estado, selo, arquivo, texto, tipo_pessoa}` — ou `{estado: SUCESSO, selo: null,
     * documento_recusado: true, mensagem}` quando o MPF recusa o documento. O robô só ganha o token
     * do Turnstile e emite; quem lê o veredito é `CertidaoMpfDocumento`.
     */
    public function mpfCertidao(string $documento): array
    {
        return $this->chamar('post', '/mpf/certidao', [
            'documento' => $documento,
        ], (int) config('rpa.mpf.timeout', 90));
    }

    /** CND AP: um único POST emissor no Chrome, sem solver ou fallback. */
    public function sefazApCertidao(string $documento, ?string $pedidoId = null): array
    {
        if (trim((string) config('rpa.sefaz_ap.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O nó AP ainda não foi implantado e configurado.');
        }

        return $this->chamar('post', '/sefaz-ap/certidao', ['documento' => $documento,
            'pedido_id' => $pedidoId ?? (string) \Illuminate\Support\Str::uuid()],
            (int) config('rpa.sefaz_ap.timeout', 120));
    }

    /** AM: intenção vinculada ao dono; recuperar lê somente arquivos locais do RPA. */
    public function sefazAmCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_am.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço AM não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-am/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_am.timeout', 150));
    }

    /** CE: intenção vinculada ao dono; recuperar lê somente arquivos locais do RPA. */
    /** TO (10/12/2026): robô próprio no nó CJF; CNPJ ou CPF, um "Confirmar" por pedido. */
    public function sefazToCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_to.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço TO não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-to/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_to.timeout', 300));
    }

    /** PI: uma solicitação pelo portal público, com filtro e PDF original da SEFAZ-PI. */
    public function sefazPiCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_pi.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço PI não está configurado.');
        }

        return $this->chamar('post', '/sefaz-pi/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_pi.timeout', 480));
    }

    /** MT: um envio por intenção; recuperar lê apenas o resultado local do atendente. */
    public function sefazMtCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_mt.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O nó MT não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-mt/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_mt.timeout', 210));
    }

    /** RO (09/12/2026): robô próprio no nó CJF; CNPJ ou CPF, um envio por pedido. */
    public function sefazRoCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_ro.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço RO não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-ro/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_ro.timeout', 150));
    }

    public function sefazCeCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_ce.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço CE não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-ce/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_ce.timeout', 150));
    }

    /** AL: intenção vinculada ao dono; recuperar lê somente arquivos locais do RPA. */
    public function sefazAlCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_al.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço AL não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-al/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_al.timeout', 150));
    }

    /** SC: intenção vinculada ao dono; recuperar lê somente arquivos locais do RPA. */
    public function sefazScCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_sc.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço SC não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-sc/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_sc.timeout', 150));
    }

    /** RR: entrega de original existente, intenção/dono; sem configuração não envia. */
    public function sefazRrCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false, ?string $nome = null): array
    {
        if (trim((string) config('rpa.sefaz_rr.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço RR não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-rr/'.($recuperar ? 'recuperar' : 'certidao'),
            // `nome`: razão social do alvo, usada só se o portal não preencher sozinho (09/12/2026).
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel]
                + ($recuperar || trim((string) $nome) === '' ? [] : ['nome' => mb_substr(trim((string) $nome), 0, 150)]),
            (int) config('rpa.sefaz_rr.timeout', 150));
    }

    /** SE: uma intenção/dono; runtime decide recuperação sem reemissão. */
    public function sefazSeCertidao(string $documento, string $pedidoId, string $responsavel, bool $recuperar = false): array
    {
        if (trim((string) config('rpa.sefaz_se.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço SE não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-se/'.($recuperar ? 'recuperar' : 'certidao'),
            ['documento' => $documento, 'pedido_id' => $pedidoId, 'responsavel_id' => $responsavel],
            (int) config('rpa.sefaz_se.timeout', 180));
    }

    /** DF: um POST nativo e relatório PDF; nó isolado explícito, sem retry. Turnstile pago só após falha nativa. */
    public function sefazDfCertidao(string $documento, ?string $pedidoId = null): array
    {
        if (trim((string) config('rpa.sefaz_df.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço DF não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-df/certidao', ['documento' => $documento,
            'pedido_id' => $pedidoId ?? (string) \Illuminate\Support\Str::uuid()],
            (int) config('rpa.sefaz_df.timeout', 120));
    }

    /** PB: um POST ATF com captcha nativo; sem solver pago, retry ou fallback. */
    public function sefazPbCertidao(string $documento, ?string $pedidoId = null): array
    {
        if (trim((string) config('rpa.sefaz_pb.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço PB não está configurado; nenhum pedido enviado.');
        }

        return $this->chamar('post', '/sefaz-pb/certidao', ['documento' => $documento,
            'pedido_id' => $pedidoId ?? (string) \Illuminate\Support\Str::uuid()],
            (int) config('rpa.sefaz_pb.timeout', 120));
    }

    /** SP: POST emissor e download no perfil exclusivo; sem relogin, retry ou fallback. */
    public function sefazSpCertidao(string $documento, ?string $pedidoId = null): array
    {
        if (trim((string) config('rpa.sefaz_sp.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço autenticado SP ainda não foi implantado e configurado.');
        }

        return $this->chamar('post', '/sefaz-sp/certidao', ['documento' => $documento,
            'pedido_id' => $pedidoId ?? (string) \Illuminate\Support\Str::uuid()],
            (int) config('rpa.sefaz_sp.timeout', 150));
    }

    /** PE: Certidão de Regularidade Fiscal no atendente dedicado. */
    public function sefazPeCertidao(string $documento, string $pedidoId): array
    {
        if (trim((string) config('rpa.sefaz_pe.base_url', '')) === '') {
            return $this->falha('RPA_NAO_CONFIGURADO', 'O serviço autenticado PE ainda não foi implantado e configurado.');
        }

        return $this->chamar('post', '/sefaz-pe/certidao', ['documento' => $documento,
            'pedido_id' => $pedidoId],
            (int) config('rpa.sefaz_pe.timeout', 540));
    }

    /**
     * CEAT "física" dos TRTs 5, 7, 11 e 18 pelo nó `rpa-ceat`. O requerente (nome + CPF do dono da
     * conta) só o TRT18 exige, e ele NUNCA é inventado.
     *
     * Devolve `{estado, trt, arquivo, texto, ms, vouchers, tentativas}` ou `{estado: SUCESSO,
     * documento_recusado: true, mensagem}`. Quem lê o veredito é `CeatRpaDocumento`.
     */
    public function ceatEmitir(int $trt, string $documento, ?string $requerenteNome = null, ?string $requerenteCpf = null): array
    {
        return $this->chamar('post', '/ceat/emitir', array_filter([
            'trt' => $trt,
            'documento' => $documento,
            'requerente_nome' => $requerenteNome,
            'requerente_cpf' => $requerenteCpf,
        ], fn ($v) => $v !== null && $v !== ''), (int) config('rpa.ceat.timeout', 600));
    }

    /**
     * Certidão Negativa de Nada Consta do **TJES**, PF ou PJ, sem login e sem captcha.
     *
     * `$instancia` é `1` (Fóruns) ou `2` (Tribunal) e `$natureza` é o código do portal — `99`
     * (todas exceto família), `1`, `5`, `6`, `98`, `3`, `11` no 1º grau; só `1` e `5` no 2º. O nó
     * recusa o par inválido com `422` antes de abrir navegador.
     *
     * Devolve `{estado, numero, nada_consta, emitida_em, validade_dias, validade_ate, arquivo,
     * texto}`. Quem transforma `nada_consta` em veredito é a FONTE, não este cliente.
     */
    public function tjesCertidao(
        string $documento,
        string $nome,
        string $instancia = '1',
        string $natureza = '99',
        string $pessoa = 'PJ',
        ?string $nomeMae = null,
        ?string $nomePai = null,
    ): array {
        return $this->chamar('post', '/tjes/certidao', array_filter([
            'pessoa' => $pessoa,
            'documento' => $documento,
            'nome' => $nome,
            'instancia' => $instancia,
            'natureza' => $natureza,
            'nome_mae' => $nomeMae,
            'nome_pai' => $nomePai,
        ], fn ($v) => $v !== null && $v !== ''), (int) config('rpa.tjes.timeout', 180));
    }

    /**
     * Token do AWS WAF de um portal com desafio SILENCIOSO, tirado pelo Chrome honesto do nó TJES na
     * sessão residencial `$sessao` (13/11/2026, TRT12). O token é preso ao IP: quem o usa sai pela
     * MESMA sessão. Devolve `{estado, token, expira_em, sessao, segundos}` ou a falha classificada —
     * `CAPTCHA_VISIVEL` quando a borda pede imagem (TRT3), que repetir não resolve.
     *
     * Contrato: `docker/rpa/src/tjes/aws-waf.mjs`.
     */
    public function awsWafToken(string $url, string $sessao): array
    {
        return $this->chamar('post', '/aws-waf/token', ['url' => $url, 'sessao' => $sessao], (int) config('rpa.tjes.timeout_waf', 90));
    }

    /**
     * Certidão da Justiça Federal da 3ª Região (SP/MS), PF ou PJ, sem login.
     *
     * Devolve `{estado, emitida: true, arquivo, texto}` — ou `{estado: SUCESSO, emitida: false,
     * motivo|documento_recusado, mensagem}` quando o TRF3 não emite. Quem lê o veredito é
     * `CertidaoTrf3Documento`.
     *
     * @param  string  $tipo  CIVEL | CRIMINAL | ELEITORAL
     */
    public function trf3Certidao(string $documento, string $tipo = 'CIVEL', string $abrangencia = 'REGIONAL'): array
    {
        return $this->chamar('post', '/trf3/certidao', [
            'documento' => $documento,
            'tipo' => $tipo,
            'abrangencia' => $abrangencia,
        ], (int) config('rpa.trf3.timeout', 150));
    }

    /**
     * Certidão da Justiça Federal da 6ª Região (MG): o lado PJe pelo robô, juntado ao PDF do eproc
     * que o Laravel já emitiu (`$eprocArquivo`, relativo a `storage/app`).
     *
     * Devolve `{estado, pje: {situacao: negativa|consta, pedido_id, texto}, eproc: {texto}|null, arquivo}`.
     *
     * @param  string  $tipo  civel | criminal | eleitoral
     */
    public function trf6Certidao(string $documento, string $tipo, ?string $eprocArquivo = null): array
    {
        return $this->chamar('post', '/trf6/certidao', array_filter([
            'documento' => $documento,
            'tipo' => $tipo,
            'eproc_arquivo' => $eprocArquivo,
        ]), (int) config('rpa.trf6.timeout', 120));
    }

    /**
     * Vários tipos de certidão do TRF3 para o MESMO documento, em paralelo (uma janela por tipo, até 2 ao mesmo tempo).
     * Devolve `{estado, resultados: {CIVEL: {...}, CRIMINAL: {...}}}` — cada tipo no formato de
     * {@see trf3Certidao()}, ou a falha dele no lugar.
     *
     * @param  list<string>  $tipos  CIVEL | CRIMINAL | ELEITORAL
     */
    public function trf3Certidoes(string $documento, array $tipos, string $abrangencia = 'REGIONAL'): array
    {
        return $this->chamar('post', '/trf3/certidoes', [
            'documento' => $documento,
            'tipos' => array_values($tipos),
            'abrangencia' => $abrangencia,
        ], (int) config('rpa.trf3.timeout', 150));
    }

    /**
     * Vários tipos de certidão do TRF6 para o MESMO documento: uma página do PJe, um POST por tipo,
     * cada um juntado ao PDF do eproc daquele tipo. Devolve `{estado, resultados: {civel: {...}}}` —
     * cada tipo no formato de {@see trf6Certidao()}, ou a falha dele no lugar.
     *
     * @param  list<array{tipo: string, eproc_arquivo?: string|null}>  $pedidos
     */
    public function trf6Certidoes(string $documento, array $pedidos): array
    {
        return $this->chamar('post', '/trf6/certidoes', [
            'documento' => $documento,
            'pedidos' => array_values(array_map(fn (array $p) => array_filter($p), $pedidos)),
        ], (int) config('rpa.trf6.timeout', 120));
    }

    /**
     * TJBA — o PDF OFICIAL de uma certidão JÁ EMITIDA, pelo fluxo "Consultar Certidão" do portal.
     *
     * Não emite nada: a emissão é HTTP direto na API (`TjbaCertidoesProvider`). O robô abre o portal,
     * consulta pelo número e clica "Imprimir" — o PDF é o que o `pdfMake` do TRIBUNAL gera. Devolve
     * `{estado, arquivo (relativo a storage/app), bytes, sha256, texto}`; o `texto` é o que o
     * Laravel confere contra o veredito antes de adotar o arquivo.
     *
     * `$timeout` é o orçamento de QUEM chama: 20 s no caminho junto da emissão, folga no job.
     *
     * @return array<string, mixed>
     */
    public function tjbaDocumento(string $instancia, string $documento, string $numero, int $timeout): array
    {
        return $this->chamar('post', '/tjba/documento', [
            'instancia' => $instancia,
            'documento' => $documento,
            'numero' => $numero,
        ], $timeout);
    }

    /**
     * JUCESP — busca REVERSA: em quais empresas paulistas o documento consta como sócio.
     *
     * Gêmea gratuita da `jucesp_nire_socio` (InfoSimples, R$ 0,28): mesma origem, mesmo dado, sem
     * provedor no meio. Devolve `{estado: SUCESSO|VAZIO, total, empresas[]}` na hora, ou
     * `{estado: CAPTCHA_PENDENTE, sessao, imagemBase64}` quando a origem pede o código da imagem —
     * aí a aba fica VIVA e quem fecha o ciclo é `jucespSocioCaptcha()`.
     *
     * @return array<string, mixed>
     */
    public function jucespSocioEmpresas(string $documento): array
    {
        return $this->chamar('post', '/jucesp/socio-empresas', ['documento' => $documento],
            (int) config('rpa.jucesp.timeout', 180));
    }

    /**
     * JUCESP — responde o código da imagem NA MESMA ABA e colhe a relação.
     *
     * 🔴 A sessão é obrigatória e efêmera (3 min): o `guid` do desafio morre com a aba, então
     * reabrir a busca para responder geraria um desafio novo e invalidaria o que já foi resolvido.
     *
     * @return array<string, mixed>
     */
    public function jucespSocioCaptcha(string $sessao, string $resposta): array
    {
        return $this->chamar('post', '/jucesp/socio-empresas/captcha',
            ['sessao' => $sessao, 'resposta' => $resposta],
            (int) config('rpa.jucesp.timeout', 180));
    }

    /**
     * DUC de SP: abre o formulário anônimo do DUC e devolve o captcha do formulário
     * (`CAPTCHA_PENDENTE`, `tipo` `form`), com a aba viva no robô por até 3 min.
     *
     * @return array<string, mixed>
     */
    public function spCertidaoMobiliaria(string $documento): array
    {
        return $this->chamar('post', '/sp-iptu/certidao', ['tipo' => 'mobiliaria', 'documento' => $documento, 'prazo' => $this->prazoSpIptu()],
            (int) config('rpa.sp_iptu.timeout', 150));
    }

    public function spIptuCertidao(string $sql): array
    {
        return $this->chamar('post', '/sp-iptu/certidao', ['sql' => $sql, 'prazo' => $this->prazoSpIptu()],
            (int) config('rpa.sp_iptu.timeout', 150));
    }

    /**
     * IPTU de SP: responde o captcha pendente NA MESMA ABA. Devolve o próximo desafio
     * (`CAPTCHA_PENDENTE` com `tipo` `form` ou `f5`), a recusa da prefeitura (`VAZIO` com
     * `mensagem`) ou o PDF (`SUCESSO` com `pdfBase64` e `texto`).
     *
     * @return array<string, mixed>
     */
    public function spIptuResponder(string $sessao, string $resposta): array
    {
        return $this->chamar('post', '/sp-iptu/certidao/captcha',
            ['sessao' => $sessao, 'resposta' => $resposta, 'prazo' => $this->prazoSpIptu()],
            (int) config('rpa.sp_iptu.timeout', 150));
    }

    /** IPTU de SP: fecha no robô a aba de uma emissão que o Laravel abandonou. */
    public function spIptuEncerrar(string $sessao): array
    {
        return $this->chamar('post', '/sp-iptu/certidao/encerrar', ['sessao' => $sessao], 15);
    }

    /**
     * Até quando (epoch em ms) o Laravel ainda lê a resposta: o timeout menos 5 s de folga. O robô
     * descarta o pedido que esperou na fila serial além disso, em vez de abrir uma aba órfã.
     */
    private function prazoSpIptu(): int
    {
        return now()->getTimestampMs() + ((int) config('rpa.sp_iptu.timeout', 150) - 5) * 1000;
    }

    public function jucerLoginAbrir(): array
    {
        return $this->chamar('post', '/jucer/login/abrir');
    }

    /**
     * JUCER — etapa 2a: abre o desafio visual do hCaptcha NA ABA e devolve o que classificar.
     *
     * Resposta: `{pronto: true, token}` quando o hCaptcha liberou sem desafio, ou
     * `{pronto: false, instrucao, grade, referencia, linhas, colunas}` com os PNGs em base64.
     *
     * 🔴 Chamar de novo depois do `responder` devolve a rodada SEGUINTE — é o laço do
     * `JucerLoginService`, e é por isso que ninguém precisa saber quantas rodadas virão.
     *
     * @return array<string, mixed>
     */
    public function jucerLoginDesafio(string $sessao, string $operacao = 'login-certificate', ?string $cpf = null): array
    {
        return $this->chamar('post', '/jucer/login/desafio', array_filter([
            'sessao' => $sessao,
            'operacao' => $operacao,
            'cpf' => $cpf,
        ], static fn ($v) => $v !== null));
    }

    /**
     * JUCER — etapa 2b: clica os ladrilhos apontados pela classificação.
     *
     * `$cliques` é 1-based, exatamente como o 2Captcha devolve em `solution.click`.
     *
     * @param  list<int>  $cliques
     * @return array<string, mixed>
     */
    public function jucerLoginResponderDesafio(string $sessao, array $cliques): array
    {
        return $this->chamar('post', '/jucer/login/desafio/responder', [
            'sessao' => $sessao,
            'cliques' => array_values($cliques),
        ]);
    }

    /**
     * JUCER — etapa 2c: pede rodada NOVA quando a classificação não deu conta.
     *
     * `Workers could not solve the Captcha` acontece. Recarregar custa uma classificação; abortar
     * custa o login inteiro, porque o `authorization_id` da tela não se recupera.
     *
     * @return array<string, mixed>
     */
    public function jucerLoginRecarregarDesafio(string $sessao): array
    {
        return $this->chamar('post', '/jucer/login/desafio/recarregar', ['sessao' => $sessao]);
    }

    /**
     * JUCER — etapa 3: envia o formulário e entra com o certificado A1 (mTLS no host do gov.br).
     *
     * 🔴 **Não envia nada e não passa token.** Quem enviou o formulário foi o JavaScript do
     * gov.br, no instante em que o captcha caiu — pelo botão que a etapa 2a clicou. Montar o envio
     * por fora foi o que produziu `Captcha inválido` (`ERL0033800` / `ERL0000900`) com token e
     * certificado bons, na corrida de 2026-08-29. Aqui só se espera a navegação e se lê a tela.
     *
     * @return array<string, mixed>
     */
    public function jucerLoginEntrar(string $sessao): array
    {
        return $this->chamar('post', '/jucer/login/entrar', ['sessao' => $sessao]);
    }

    /** Devolve a aba ao contêiner sem esperar o varredor de 5 min. @return array<string, mixed> */
    public function jucerLoginDescartar(string $sessao): array
    {
        return $this->chamar('post', '/jucer/login/descartar', ['sessao' => $sessao]);
    }

    /**
     * TJPA — etapa 1: abre a tela de entrada, preenche o documento e arma o hCaptcha.
     *
     * 🔴 A porta é `/solicitacao-certidao`. A tela de emissão é CONFERÊNCIA e chega com o
     * documento `disabled`: robô que comece por ela trava em silêncio.
     *
     * Para CPF, a origem também exige a data de nascimento já nesta tela. Para emissão,
     * `$exigirEmissao` confere a trava antes de abrir a sessão.
     *
     * @return array<string, mixed> `{sessao, expiraEmMs}`
     */
    public function tjpaCertidaoAbrir(string $documento, string $tipoPessoa = 'CNPJ', ?string $nascimento = null, bool $exigirEmissao = false): array
    {
        return $this->chamar('post', '/tjpa/certidao/abrir', array_filter([
            'documento' => preg_replace('/\D/', '', $documento),
            'tipo_pessoa' => strtoupper($tipoPessoa),
            'nascimento' => $nascimento,
        ], static fn ($v) => $v !== null && $v !== '') + ($exigirEmissao ? ['exigir_emissao' => true] : []));
    }

    /**
     * TJPA — etapa 2a: devolve o que precisa ser classificado.
     *
     * Resposta: `{pronto: true}` quando o hCaptcha liberou sem desafio, ou
     * `{pronto: false, enunciado, imagem, maxCliques, animado}` com o PNG do canvas em base64.
     *
     * ⚠️ Pode demorar sem cobrar nada: a rota GIRA o desafio de graça enquanto o enunciado for a
     * variante adversária, que o trabalhador genérico não resolve.
     *
     * @return array<string, mixed>
     */
    public function tjpaCertidaoDesafio(string $sessao): array
    {
        return $this->chamar('post', '/tjpa/certidao/desafio', ['sessao' => $sessao]);
    }

    /**
     * TJPA — etapa 2b: clica os pontos apontados pela classificação e envia a rodada.
     *
     * `$resposta` depende da `forma` que a rota acima devolveu: lista de ÍNDICES 1-based quando
     * a rodada veio em `grade` (saída de `TwoCaptcha::classificarGrade`), ou lista de
     * `['x' => int, 'y' => int]` quando veio em `canvas` (saída de `::resolverCoordenadas`).
     *
     * Devolve `desfecho`: `TOKEN` · `OUTRA_RODADA` · `RECUSADO` · `VERIFICANDO` · `TELA_PARADA`.
     *
     * @param  list<int>|list<array{x:int,y:int}>  $resposta
     * @return array<string, mixed>
     */
    public function tjpaCertidaoResponderDesafio(string $sessao, array $resposta): array
    {
        return $this->chamar('post', '/tjpa/certidao/desafio/responder', [
            'sessao' => $sessao,
            'resposta' => array_values($resposta),
        ]);
    }

    /** TJPA — etapa 3: atravessa o portão e chega à conferência. Não emite. @return array<string, mixed> */
    public function tjpaCertidaoPesquisar(string $sessao): array
    {
        return $this->chamar('post', '/tjpa/certidao/pesquisar', ['sessao' => $sessao]);
    }

    /**
     * TJPA — etapa 4: EMITE. 🔴 É ato, com trava própria no contêiner
     * (`RPA_TJPA_PERMITIR_EMISSAO`, desligada por padrão).
     *
     * A certidão é gratuita na origem — a gratuidade está escrita no documento —, então o custo é
     * só o do solver. O veredito é da ORIGEM: `temProcesso` vem do campo `erro` dela, e quando é
     * falso a resposta traz `documentoBase64` com o PDF de fé pública.
     *
     * @param  array<string, string>  $campos  campos extras do formulário, por `formcontrolname`
     * @return array<string, mixed>
     */
    public function tjpaCertidaoEmitir(
        string $sessao,
        string $razaoSocial = '',
        string $natureza = '',
        string $tipoCertidao = '',
        array $campos = [],
        ?int $timeout = null,
        ?string $estadoCivil = null,
        ?string $naturalidade = null,
        ?string $nacionalidade = null,
    ): array {
        return $this->chamar('post', '/tjpa/certidao/emitir', [
            'sessao' => $sessao,
            'razao_social' => $razaoSocial,
            'natureza' => $natureza,
            'tipo_certidao' => $tipoCertidao,
            'campos' => $campos,
        ] + array_filter([
            'estado_civil' => $estadoCivil,
            'naturalidade' => $naturalidade,
            'nacionalidade' => $nacionalidade,
        ], fn ($valor) => $valor !== null), $timeout);
    }

    /** Devolve a aba ao contêiner sem esperar o varredor. Idempotente. @return array<string, mixed> */
    public function tjpaCertidaoDescartar(string $sessao): array
    {
        return $this->chamar('post', '/tjpa/certidao/descartar', ['sessao' => $sessao]);
    }

    /**
     * TJRJ / CJE — anda as 5 primeiras telas do assistente e para no resumo, com o hCaptcha armado.
     *
     * 🔴 O CJE saiu do HTTP puro porque comprar token acabou, e não dá para resolver no navegador
     * e postar pelo PHP: o token é amarrado à sessão de quem o produziu. Contrato das telas e as
     * seis armadilhas: `docs/provedores/tjrj/cje-no-navegador.md`.
     *
     * @param  array{tipoPessoa?:string,nome?:string,documento?:string,email?:string,telefone?:string}  $requerente
     * @param  array{dataNascimento?:string,nomeMae?:string,nomePai?:string}  $requerido
     * @return array<string, mixed> `{sessao, url, escolhas, expiraEmMs}`
     */
    public function tjrjCertidaoAbrir(
        array $requerente,
        string $competencia = 'CV',
        array $requerido = [],
        string $finalidade = '',
        string $complemento = '',
        string $comarcaId = '',
        bool $capital = false,
        string $comarcaPorta = '',
    ): array {
        return $this->chamar('post', '/tjrj/certidao/abrir', [
            'competencia' => strtoupper($competencia),
            'capital' => $capital,
            'comarca_porta' => $comarcaPorta,
            'requerente' => $requerente,
            'requerido' => $requerido,
            'finalidade' => $finalidade,
            'complemento' => $complemento,
            'comarca_id' => $comarcaId,
        ]);
    }

    /**
     * TJRJ — devolve o que classificar, ou `{pronto: true}` se o hCaptcha já liberou.
     *
     * ⚠️ Pode demorar sem cobrar nada: a rota gira o desafio de graça enquanto o enunciado for a
     * variante que o trabalhador genérico não resolve.
     *
     * @return array<string, mixed>
     */
    public function tjrjCertidaoDesafio(string $sessao): array
    {
        return $this->chamar('post', '/tjrj/certidao/desafio', ['sessao' => $sessao]);
    }

    /**
     * TJRJ — responde a rodada. `$resposta` segue a `forma` que a rota acima devolveu.
     *
     * @param  list<int>|list<array{x:int,y:int}>  $resposta
     * @return array<string, mixed>
     */
    public function tjrjCertidaoResponderDesafio(string $sessao, array $resposta): array
    {
        return $this->chamar('post', '/tjrj/certidao/desafio/responder', [
            'sessao' => $sessao,
            'resposta' => array_values($resposta),
        ]);
    }

    /**
     * TJRJ — 🔴 PROTOCOLA e devolve o número do requerimento.
     *
     * Duas travas no contêiner: `RPA_TJRJ_PERMITIR_PROTOCOLO` (desligada por padrão) e a
     * interceptação que aborta `POST /validaresumo` até esta chamada liberá-lo.
     *
     * ⚠️ Teto da origem: **10 requerimentos por dia por REQUERENTE**. É o que torna "o requerente
     * é o próprio consultado" decisão de produto, e quem conta é o Laravel — o robô não.
     *
     * @return array<string, mixed>
     */
    public function tjrjCertidaoProtocolar(string $sessao, ?int $timeout = null): array
    {
        return $this->chamar('post', '/tjrj/certidao/protocolar', ['sessao' => $sessao], $timeout);
    }

    /** Devolve a aba ao contêiner sem esperar o varredor. Idempotente. @return array<string, mixed> */
    public function tjrjCertidaoDescartar(string $sessao): array
    {
        return $this->chamar('post', '/tjrj/certidao/descartar', ['sessao' => $sessao]);
    }

    /**
     * Saldo pré-pago da conta no PNB. Grátis.
     *
     * `$timeout` existe para quem responde a uma TELA: a leitura entra na fila por conta do robô e,
     * atrás de um pagamento, esperaria o prazo padrão inteiro.
     *
     * @return array<string, mixed>
     */
    public function saldo(?int $timeout = null): array
    {
        return $this->chamar('post', '/onr/pnb/saldo', [], $timeout);
    }

    /**
     * Cria o pedido e a cobrança no portal, e PARA antes do dinheiro. Grátis.
     *
     * 🔴 É o passo que existe para o nosso lado GRAVAR `protocolo`, `slug` e `cobranca_uuid` antes
     * de qualquer débito. O pedido nasce "Aguardando pagamento" e vence em 5 dias — abandoná-lo não
     * custa nada, enquanto perder os ids de um pedido pago custou R$ 15,24 em 2026-08-19.
     *
     * @return array<string, mixed>
     */
    public function criarPedido(\App\Services\Rpa\Dto\PesquisaPreviaConsulta $consulta): array
    {
        return $this->chamar('post', '/onr/pnb/criar', $consulta->paraContratoOficial());
    }

    /**
     * Resultado de um pedido já pago. Grátis.
     *
     * É a ETAPA 2 do motor: o poll não pode depender de a chamada que pagou continuar viva — ela
     * dura ~1 min e um worker preso nela é um worker que não atende mais ninguém.
     *
     * @return array<string, mixed>
     */
    public function resultadoPesquisa(string $slug): array
    {
        return $this->chamar('post', '/onr/pnb/resultado', ['slug' => $slug], (int) config('rpa.onr.resultado_timeout', 540));
    }

    /**
     * Comprovante OFICIAL: a tela do relatório do ONR impressa em PDF. Grátis e read-only — o
     * pedido já foi pago, isto só lê.
     *
     * 🔴 O PDF NÃO volta no corpo: o container grava no volume compartilhado e devolve
     * `caminhoLaravel`, relativo ao disco `local`. Um relatório de centenas de cartórios em base64
     * dentro de um JSON é megabytes atravessando a rede interna sem motivo.
     *
     * @return array<string, mixed>
     */
    public function comprovanteOficial(string $slug): array
    {
        // 🔴 TETO PRÓPRIO, menor que o do RPA. Esta chamada roda no FIM do job, que já pode ter
        // gasto 180 s na espera de tela. Com o teto geral (180 s) o pior caso soma ~360 s — e o SSE
        // do progresso vive 5 min, então a tela do cliente congelaria antes de o job terminar.
        // A impressão medida leva ~45 s; 90 s dá folga de sobra e mantém a soma dentro da janela.
        // Estourar aqui não perde nada: cai no comprovante sintético.
        return $this->chamar(
            'post', '/onr/pnb/comprovante', ['slug' => $slug],
            (int) config('rpa.onr.comprovante_timeout', 90),
        );
    }

    /**
     * Só os números da origem — alcance da busca e recibo do emolumento —, sem imprimir nada.
     *
     * ~1 s contra ~10 s da impressão. Serve ao caminho crítico: estes números alimentam o card e o
     * comprovante sintético, que na busca NEGATIVA é o documento final (o ONR não emite relatório
     * sem achado). A impressão é peça de arquivo e vai por fora, em job próprio.
     *
     * @return array<string, mixed>
     */
    public function leiturasOficiais(string $slug): array
    {
        return $this->chamar(
            'post', '/onr/pnb/comprovante', ['slug' => $slug, 'somenteLeituras' => true],
            (int) config('rpa.onr.leituras_timeout', 30),
        );
    }

    /**
     * Ficha da cobrança no SIPE — "o dinheiro saiu?". Grátis e read-only.
     *
     * 🔴 Responde independente do PNB, que é o lado que cai. `status: "Efetivado"` com
     * `vendorStatus: null` significa PAGO e serviço não iniciado — o caso que a reconciliação
     * precisa distinguir de "pedido sumiu".
     *
     * @return array<string, mixed>
     */
    public function cobranca(string $cobrancaId): array
    {
        return $this->chamar('post', '/onr/pnb/cobranca', ['cobrancaId' => $cobrancaId]);
    }

    /**
     * 🔴 PAGA um pedido que já existe (pendente). Custa emolumento — mesma trava do protocolo.
     *
     * Existe porque "criar-sem-pagar" é o risco REAL medido: o pedido nasce em "Aguardando
     * pagamento" sem debitar, e retomar é mais barato e mais correto que protocolar de novo.
     *
     * @return array<string, mixed>
     */
    public function pagarPendente(string $slug, string $cobrancaId, ?bool $esperar = null): array
    {
        // `esperar: false` = o robô devolve logo depois do débito e solta a fila da conta; quem busca
        // o resultado é `AcompanharPesquisaPreviaJob`. Ver `rpa.onr.pagar_sem_esperar`.
        $esperar ??= ! config('rpa.onr.pagar_sem_esperar', true);

        return $this->chamar('post', '/onr/pnb/pagar', [
            'slug' => $slug,
            'cobrancaId' => $cobrancaId,
            'esperar' => $esperar,
        ], (int) config('rpa.onr.pagar_timeout', 240));
    }

    /**
     * Cobertura por UF na origem: cartórios alcançados, indisponíveis e VALOR da pesquisa. Grátis.
     *
     * É com isto que `config('rpa.onr.cobertura_por_uf')` se atualiza — a vitrine mede a cobertura
     * em vez de copiar texto de página. O preço varia por estado (16x entre SP e RJ), então quem
     * for orçar uma busca nacional precisa desta tabela, não de uma lista de siglas.
     *
     * @return array<string, mixed>
     */
    public function cobertura(int $plataformaId = 2): array
    {
        return $this->chamar('post', '/onr/pnb/cobertura', ['plataformaId' => $plataformaId]);
    }

    /**
     * Listagem de pedidos do PNB — a fonte de verdade da reconciliação (F3). Grátis.
     *
     * @return array<string, mixed>
     */
    public function listagem(array $filtros = []): array
    {
        return $this->chamar('post', '/onr/pnb/listagem', $filtros);
    }

    /**
     * 🔴 PROTOCOLA E PAGA uma Pesquisa Prévia no PNB. Custa emolumento.
     *
     * O container cria o pedido, paga pelo saldo, faz o poll (~1 min) e devolve o resultado já
     * estruturado. A trava `rpa.onr.permitir_protocolo` é conferida no ADAPTER antes de chegar aqui,
     * e o container a confere de novo — duas travas, como manda a invariante.
     *
     * @return array<string, mixed>
     */
    public function protocolarPesquisaPrevia(\App\Services\Rpa\Dto\PesquisaPreviaConsulta $consulta, ?string $chaveAutorizacao = null): array
    {
        return $this->chamar('post', '/onr/pnb/pesquisa', $consulta->paraContratoOficial()
            + array_filter(['chave_autorizacao' => $chaveAutorizacao]));
    }

    /**
     * Print da tela de uma origem que não emite documento (CETESB, SIAM/MG).
     *
     * 🔴 **Não navega no portal.** O container renderiza o HTML que o Laravel já baixou e arquivou,
     * a partir do volume compartilhado — a imagem tem de ser daqueles bytes, cujo SHA-256 vai
     * impresso no comprovante, e não de uma segunda visita que poderia trazer outra tela (ou bater
     * de novo num servidor público de graça).
     *
     * As imagens NÃO voltam no corpo, pelo mesmo motivo do comprovante do ONR: o container grava
     * PNG no volume e devolve os caminhos, relativos à raiz `/dados` (= `storage/`).
     *
     * @param  list<array{titulo?:string,arquivo:string,base_url?:string}>  $paginas  caminhos relativos a `storage/`
     * @return array<string, mixed>
     */
    public function capturarTelas(array $paginas, string $destino): array
    {
        $captura = (array) config('consultas.comprovantes.paginas_origem.captura', []);

        return $this->chamar('post', '/captura', [
            'paginas' => array_values($paginas),
            'destino' => $destino,
            // Quem carimbou a imagem. Vai daqui porque a marca é decisão do produto, não do
            // container — trocar de marca não pode exigir rebuild da imagem do RPA.
            'emissor' => \App\Support\Marca::nome(),
            'largura' => (int) ($captura['largura'] ?? 1366),
            'altura_fatia' => (int) ($captura['altura_fatia'] ?? 1700),
            'max_fatias' => (int) ($captura['max_fatias'] ?? 4),
        ], (int) ($captura['timeout'] ?? 120));
    }

    /**
     * Lê o endpoint de resultados do Portal da Transparência DE DENTRO do navegador.
     *
     * 🔴 **Não é preciosismo: é a única forma que passa.** Medido em 2026-09-05, com o MESMO cookie
     * `aws-waf-token`: o cliente HTTP do Laravel leva `405` (a página do desafio) e o chromium leva
     * `200`. O AWS WAF pontua a impressão digital do cliente — TLS, ordem de cabeçalhos — além do
     * cookie. Quem tem as duas coisas é o contêiner.
     *
     * Devolve o corpo CRU em `corpo`; quem interpreta e casa com o alvo é o
     * `PortalSancaoLocalizador`. O CPF do alvo nunca chega ao contêiner.
     *
     * @return array<string, mixed>
     */
    public function portalTransparenciaBuscar(string $url, string $cookie): array
    {
        return $this->chamar('post', '/portal/buscar', [
            'url' => $url,
            'cookie' => $cookie,
        ], (int) config('consultas.providers.portal_transparencia.comprovante_timeout', 120));
    }

    /**
     * Imprime uma página do Portal da Transparência em PDF — o comprovante OFICIAL das fontes de
     * sanção da CGU.
     *
     * 🔴 **Ao contrário de `capturarTelas()`, isto NAVEGA na origem.** Aquela fotografa bytes que
     * o Laravel já arquivou; esta traz a página que o órgão monta, com a data da consulta e a
     * origem dos dados no cabeçalho. É o equivalente do `site_receipt` da revenda, e a peça de
     * maior qualidade que esta família admite — a API da CGU não emite certidão nenhuma.
     *
     * O `$cookie` é o `aws-waf-token` já resolvido pelo `PortalWafToken`: o contêiner não fala com
     * solucionador de captcha. WAF barrando volta como `409 CAPTCHA_VISIVEL` — sinal de "renove o
     * token", nunca de "repita igual".
     *
     * @return array<string, mixed> `arquivo` vem relativo a `storage/app`, começando em `rpa/`
     */
    public function portalTransparenciaImprimir(string $url, string $cookie, string $rotulo): array
    {
        return $this->chamar('post', '/portal/imprimir', [
            'url' => $url,
            'cookie' => $cookie,
            'rotulo' => $rotulo,
            'espera_ms' => (int) config('consultas.providers.portal_transparencia.comprovante_espera_ms', 3500),
        ], (int) config('consultas.providers.portal_transparencia.comprovante_timeout', 120));
    }

    /** @return array<string, mixed> */
    /**
     * TJMG/RUPE — etapa 1: monta a solicitação de certidão e pede o código de verificação.
     *
     * 🔴 **Protocola de verdade** (com a trava ligada): abre uma solicitação num tribunal, assinada
     * em nome de uma pessoa nossa. Não tem desfazer, e é por isso que há trava aqui e no container.
     *
     * O `captchaToken` é resolvido ANTES, pelo `CapSolver::resolverRecaptchaV3`, com a ação
     * `submit` — o container não resolve captcha, recebe pronto. A aba fica aberta do outro lado
     * esperando o código: quem não chamar `tjmgConfirmar` dentro do teto perde a sessão, e nenhum
     * pedido chega a existir.
     *
     * O SOLICITANTE não vai daqui — é config do container. Quem assina perante o tribunal é decisão
     * de produto (§7 do SDD), não parâmetro de chamada.
     *
     * @param  array<string, mixed>  $alvo  nomePesquisado, documento, natureza, comarcaId, (identidade, nomeMae, nomePai)
     * @return array<string, mixed>
     */
    public function tjmgIniciarCertidao(array $alvo, string $captchaToken): array
    {
        if (! (bool) config('rpa.tjmg.permitir_protocolo', false)) {
            return $this->falha(
                self::CODIGO_TJMG_TRAVADO,
                'protocolar no TJMG está travado (RPA_TJMG_PERMITIR_PROTOCOLO=false). '
                .'Abrir solicitação num tribunal em nome nosso não tem desfazer.'
            );
        }

        return $this->chamar('post', '/tjmg/certidao/iniciar', $alvo + ['captchaToken' => $captchaToken]);
    }

    /**
     * TJMG/RUPE — etapa 2: devolve o código que chegou por e-mail e GRAVA a solicitação.
     *
     * O código só vale na sessão da etapa 1 — daí o `$sessao`, e daí não haver como reabrir a tela
     * e tentar de novo. Falhou, o caminho é recomeçar do zero, nunca reenviar este.
     *
     * @return array<string, mixed>
     */
    public function tjmgConfirmarCertidao(string $sessao, string $codigo, string $captchaToken): array
    {
        return $this->chamar('post', '/tjmg/certidao/confirmar', [
            'sessao' => $sessao,
            'codigo' => $codigo,
            'captchaToken' => $captchaToken,
        ]);
    }

    /**
     * TJMG/RUPE — andamento de uma solicitação já protocolada. Leitura pura: não protocola.
     *
     * É o poll da etapa 2 do `CertidaoPedido`. Sem trava, de propósito: perguntar como está um
     * pedido que já existe não cria nada.
     *
     * @return array<string, mixed>
     */
    public function tjmgAndamentoCertidao(string $numeroSolicitacao, string $captchaToken): array
    {
        return $this->chamar('post', '/tjmg/certidao/andamento', [
            'numeroSolicitacao' => $numeroSolicitacao,
            'captchaToken' => $captchaToken,
        ]);
    }

    /**
     * PJe — relação de processos de uma parte, por CPF/CNPJ.
     *
     * LEITURA PURA: não protocola, não emite, não gasta emolumento. Por isso não há trava de ato,
     * ao contrário do ONR e do TJMG.
     *
     * 🔴 **Por que passa pelo container e o e-SAJ não.** O e-SAJ devolve HTML pronto a `curl`. O PJe
     * não: o botão faz `A4J.AJAX.Submit` SEM `reRender`, então o RichFaces responde só com o painel
     * de mensagens e a tabela nunca chega. Pior, um POST sem `AJAXREQUEST` renderiza a listagem
     * PADRÃO — 18,5 milhões de linhas no TJMG — que parece filtro ignorado e não é: é a ação de
     * busca que não rodou. Contrato: `docs/plataforma/rpa/pje-consulta-publica.md`.
     *
     * `$abrirFichas` decide o custo: `false` é UMA navegação (a relação); `true` é uma navegação por
     * processo, até `RPA_PJE_MAX_FICHAS`. O monitoramento por parte quer a relação; a consulta
     * avulsa quer as fichas.
     *
     * @return array<string, mixed>
     */
    public function pjeProcessosPorDocumento(string $tribunal, string $documento, bool $abrirFichas = false): array
    {
        return $this->chamar('post', '/pje/processos', [
            'tribunal' => $tribunal,
            'documento' => $documento,
            'fichas' => $abrirFichas,
        ], $abrirFichas ? 300 : null);
    }

    /**
     * PJe — UM processo pelo número CNJ, com a ficha completa. É o caminho do monitoramento de
     * movimentações.
     *
     * @return array<string, mixed>
     */
    public function pjeProcessoPorNumero(string $tribunal, string $numero): array
    {
        return $this->chamar('post', '/pje/processo', [
            'tribunal' => $tribunal,
            'numero' => $numero,
        ]);
    }

    /**
     * Tribunais que o CONTAINER sabe consultar.
     *
     * 🔴 Existe para o Laravel não prometer cobertura que o container não tem. A lista vive de um
     * lado só — mantê-la nos dois faria as duas divergirem, que é como se vende monitoramento de
     * tribunal que nunca é consultado.
     *
     * @return array<string, mixed>
     */
    public function pjePortais(): array
    {
        return $this->chamar('post', '/pje/portais');
    }

    private function chamar(string $metodo, string $rota, array $corpo = [], ?int $timeout = null): array
    {
        if (! $this->configurado()) {
            return $this->falha('RPA_NAO_CONFIGURADO', 'RPA_TOKEN ausente, o container recusaria a chamada.');
        }

        // Nó ocupado com outro pedido: espera a vez em vez de devolver erro (ver `CODIGOS_OCUPADO`).
        $prazo = microtime(true) + max(0, (int) config('rpa.ocupado.espera_maxima_segundos', 90));
        $intervaloMs = max(0, (int) config('rpa.ocupado.intervalo_ms', 3000));

        while (true) {
            try {
                $resposta = $metodo === 'get'
                    ? $this->http($timeout, $rota)->get($rota)
                    : $this->http($timeout, $rota)->post($rota, $corpo);
            } catch (\Throwable $e) {
                // Conexão recusada é o container fora do ar — situação operacional, não resultado.
                Log::warning('RPA inalcançável', ['rota' => $rota, 'erro' => $e->getMessage()]);

                return $this->falha('RPA_INALCANCAVEL', $e->getMessage());
            }

            $ocupado = in_array(((array) $resposta->json())['codigo'] ?? null, self::CODIGOS_OCUPADO, true);

            if (! $ocupado || microtime(true) >= $prazo) {
                break;
            }

            usleep($intervaloMs * 1000);
        }

        $json = $resposta->json();

        if (! is_array($json)) {
            return $this->falha('RESPOSTA_ILEGIVEL', "HTTP {$resposta->status()} sem JSON");
        }

        // O `estado` vem do container e é a fonte da verdade. `?? FALHA` porque resposta sem estado
        // declarado é resposta que não se provou — e o default desta camada é sempre FALHA.
        $intermediario = in_array($json['estado'] ?? null, self::ESTADOS_INTERMEDIARIOS[$rota] ?? [], true);
        $json['estado'] = $intermediario ? $json['estado'] : EstadoLeitura::de($json['estado'] ?? null)->value;
        $json['http'] = $resposta->status();
        $json['exige_humano'] = in_array($json['codigo'] ?? null, self::CODIGOS_HUMANOS, true);

        // Sucesso fecha o disjuntor, falha de origem conta para abri-lo. Fica aqui e em nenhum outro
        // lugar: registrar também no chamador contaria a MESMA falha duas vezes, e o "duas seguidas"
        // que protege contra a chamada azarada viraria "abre na primeira".
        //
        // 🔴 SÓ para rotas do ONR. `RpaDisponibilidade` tem chave `rpa:onr:manutencao` e só o fluxo
        // da Pesquisa Prévia chama `disponivel()`. Alimentá-lo com chamadas de CNDT/TJMG/JUCER
        // acoplava alvos: um sucesso da CNDT chamava `fechar()` no disjuntor do ONR, e um `TIMEOUT`
        // da CNDT sujava o streak do ONR. Cada alvo tem o seu (a CNDT usa `CndtDisponibilidade`).
        //
        // 🔴 Fora do disjuntor: LER o que já foi pago (resultado, comprovante). Um resultado enorme que
        // estoura não diz nada sobre o ONR aceitar pedidos novos — em 2026-10-08 o download do Banco
        // do Brasil abriu o disjuntor com 14 `TIMEOUT` e tirou a Pesquisa Prévia da tela de todos.
        if (str_starts_with($rota, '/onr/') && ! in_array($rota, self::ROTAS_ONR_FORA_DO_DISJUNTOR, true)) {
            $this->disponibilidade->registrar($json);
        }

        return $json;
    }

    /**
     * Endereço do nó de RPA que serve esta rota.
     *
     * 🔴 Existe porque a CND Federal exige **Google Chrome em amd64** de verdade: onde o Google não
     * publica Chrome (arm64) o placar contra o hCaptcha da Receita é 0/120, contra 8/10 no Chrome
     * amd64. Enquanto a VPS principal era `aarch64`, essa rota saía por um nó separado alcançado
     * por túnel SSH.
     *
     * ✅ **A VPS migrou em 2026-09-06 e hoje é `x86_64`.** `RPA_CND_FEDERAL_BASE_URL` está vazia e
     * o `rpa-cnd-tunel.service` inativo (conferido 2026-09-10): a rota cai no endereço padrão, que
     * agora tem o binário certo. Este método continua aqui inerte — é o que permite religar um nó
     * externo sem tocar em fonte nenhuma.
     *
     * ⚠️ **É por ROTA, não por alvo global.** ONR, JUCER e TJMG continuam no nó principal, e têm de
     * continuar: a sessão do portal vive no volume `rpa_estado` e o certificado A1 está montado lá.
     * Apontar tudo para o nó novo derrubaria os três.
     *
     * Sem `RPA_CND_FEDERAL_BASE_URL` no `.env`, cai no endereço padrão — então o dia em que a VPS
     * for amd64 basta apagar a variável.
     */
    private function baseUrlDe(string $rota): string
    {
        if (str_starts_with($rota, '/sefaz-am/')) {
            return (string) config('rpa.sefaz_am.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-ce/')) {
            return (string) config('rpa.sefaz_ce.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-al/')) {
            return (string) config('rpa.sefaz_al.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-sc/')) {
            return (string) config('rpa.sefaz_sc.base_url', '');
        }
        if (str_starts_with($rota, '/sefaz-rr/')) {
            return (string) config('rpa.sefaz_rr.base_url', '');
        }
        if (str_starts_with($rota, '/sefaz-pi/')) {
            return (string) config('rpa.sefaz_pi.base_url', '');
        }
        // RO (10/12/2026): sem esta linha o pedido ia ao nó principal e voltava 404 (ROTA_INEXISTENTE).
        if (str_starts_with($rota, '/sefaz-mt/')) {
            return (string) config('rpa.sefaz_mt.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-ro/')) {
            return (string) config('rpa.sefaz_ro.base_url', '');
        }
        if (str_starts_with($rota, '/sefaz-to/')) {
            return (string) config('rpa.sefaz_to.base_url', '');
        }
        if (str_starts_with($rota, '/sefaz-se/')) {
            return (string) config('rpa.sefaz_se.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-df/')) {
            return (string) config('rpa.sefaz_df.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-pb/')) {
            return (string) config('rpa.sefaz_pb.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-sp/')) {
            return (string) config('rpa.sefaz_sp.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-pe/')) {
            return (string) config('rpa.sefaz_pe.base_url', '');
        }

        if (str_starts_with($rota, '/sefaz-ap/')) {
            return (string) config('rpa.sefaz_ap.base_url', '');
        }

        // SIGEF nunca envia uma rota nova ao rpa-1 que preserva as sessões gov.br.
        if (str_starts_with($rota, '/sigef/')) {
            return (string) config('sigef.base_url', 'http://rpa-sigef:3000');
        }

        // ONR (Pesquisa Prévia): nó próprio `rpa-onr` — fila serial só do ONR (no `rpa-1` ela é
        // dividida com TJMG/JUCER/PJe) e conta PJ por certificado sem recriar o `rpa-1`. Vazio = nó
        // principal. docs/provedores/onr/pesquisa-previa-escala.md
        if (str_starts_with($rota, '/onr/') && (string) config('rpa.onr.base_url', '') !== ''
            && ($this->contaOnr === null || $this->contaOnr === (string) config('rpa.onr.conta', 'principal'))) {
            return (string) config('rpa.onr.base_url');
        }

        // Certidão Unificada do CJF: nó próprio até o `rpa` ser reconstruído com a rota (ver
        // `rpa.cjf.base_url` e o serviço `rpa-cjf` no compose).
        if (str_starts_with($rota, '/cjf/')) {
            $proprio = (string) config('rpa.cjf.base_url', '');

            if ($proprio !== '') {
                return $proprio;
            }
        }

        // CRF FGTS: nó próprio (`rpa-crf`), pelo mesmo motivo do CJF — a rota não cabe no `rpa` sem
        // recriá-lo. Vazio = cai no `base_url` normal.
        if (str_starts_with($rota, '/crf-fgts/')) {
            $proprio = (string) config('rpa.crf_fgts.base_url', '');

            if ($proprio !== '') {
                return $proprio;
            }
        }

        // CEAT física dos TRTs 5/7/11/18: nó próprio (`rpa-ceat`), com proxy residencial e 2Captcha.
        if (str_starts_with($rota, '/ceat/') && (string) config('rpa.ceat.base_url', '') !== '') {
            return (string) config('rpa.ceat.base_url');
        }

        // Consulta processual do TJPA: nó dedicado (`rpa-tjpa`), Chrome honesto + saída residencial
        // rotativa (o F5 Shape do PA clampa IP). Vazio = cai no `base_url` normal, que não tem a rota.
        // Certidão de IPTU de SP: nó próprio (`rpa-sp-iptu`), porque o robô não pode entrar no `rpa-1`
        // sem recriá-lo. A aba da emissão vive no nó que a abriu: certidão, captcha e encerrar juntos.
        if (str_starts_with($rota, '/sp-iptu/') && (string) config('rpa.sp_iptu.base_url', '') !== '') {
            return (string) config('rpa.sp_iptu.base_url');
        }

        // A certidão (`/tjpa/certidao/*`) mora no mesmo nó: o `rpa-1` não tem a rota.
        if ((str_starts_with($rota, '/tjpa-processos/') || str_starts_with($rota, '/tjpa/')) && (string) config('rpa.tjpa_processos.base_url', '') !== '') {
            return (string) config('rpa.tjpa_processos.base_url');
        }

        // Certidão do TJES: nó próprio (`rpa-tjes`), porque o ES exige Chrome honesto MAIS saída
        // residencial e o `rpa-1` não pode ganhar env sem recreate (Chromes de login gov.br).
        // 🔴 O token do AWS WAF (TRT12) também: é o nó com Chrome honesto e a credencial residencial.
        if ((str_starts_with($rota, '/tjes/') || str_starts_with($rota, '/aws-waf/')) && (string) config('rpa.tjes.base_url', '') !== '') {
            return (string) config('rpa.tjes.base_url');
        }

        // Certidão do MPF: mora no nó do CJF (imagem delta com `src/mpf/`).
        if (str_starts_with($rota, '/mpf/')) {
            $proprio = (string) config('rpa.mpf.base_url', '');

            if ($proprio !== '') {
                return $proprio;
            }
        }

        // Certidões do TRF3 e do TRF6: moram no nó do CJF (imagem delta com `src/trf3/` e `src/trf6/`).
        foreach (['/trf3/' => 'rpa.trf3.base_url', '/trf6/' => 'rpa.trf6.base_url'] as $prefixo => $chave) {
            if (str_starts_with($rota, $prefixo) && (string) config($chave, '') !== '') {
                return (string) config($chave);
            }
        }

        if (str_starts_with($rota, '/cnd-federal/')) {
            $proprio = (string) config('rpa.cnd_federal.base_url', '');

            if ($proprio !== '') {
                return $proprio;
            }
        }

        // Situação cadastral de CPF: nó próprio (`rpa-cadastro-pf`), mesmo motivo do CJF/CRF.
        // Vazio = cai no `base_url` normal (que não tem a rota → indisponível, sem cobrar).
        if (str_starts_with($rota, '/cadastro-pf/')) {
            $proprio = (string) config('rpa.cadastro_pf.base_url', '');

            if ($proprio !== '') {
                return $proprio;
            }
        }

        return (string) config('rpa.base_url');
    }

    private function http(?int $timeout = null, string $rota = ''): PendingRequest
    {
        return Http::baseUrl($this->baseUrlDe($rota))
            ->withToken((string) config('rpa.token'))
            ->timeout($timeout ?? (int) config('rpa.timeout', 180))
            ->acceptJson();
    }

    /** @return array<string, mixed> */
    private function falha(string $codigo, string $mensagem): array
    {
        return [
            'estado' => EstadoLeitura::FALHA->value,
            'codigo' => $codigo,
            'mensagem' => $mensagem,
            'recuperavel' => true,
            'exige_humano' => false,
        ];
    }
}
