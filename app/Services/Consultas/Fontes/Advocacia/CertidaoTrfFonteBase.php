<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\Documento;
use App\Support\EmailPedidoCertidao;

/**
 * Contrato comum da certidão unificada da Justiça Federal (todos os TRFs em 1 chamada, via CJF).
 *
 * ⚠️ **`tipo` é ESCALAR — uma chamada paga por tipo.** Cível e criminal são duas consultas
 * (R$ 0,24 cada no provedor), logo duas fontes comerciais distintas: `certidao_trf` (cível) e
 * `certidao_trf_criminal`. É a mesma decisão já tomada em `CertidaoTrf6FonteBase`
 * (`tipo_certidao`) e em `TcuCniFonteBase` (`tipo_relacao`) — vender os dois numa fonte só
 * cobraria uma chamada e entregaria metade do documento. O eleitoral (`tipo=3`) segue sem classe:
 * não há pedido de cliente, e fonte que ninguém compra é chamada paga parada no catálogo.
 *
 * Params OBRIGATÓRIOS no endpoint (smoke lote 260 dava 606 sem eles): `tipo` e `email`.
 * Doc: docs/provedores/infosimples/README.md.
 * O e-mail é campo de solicitação da CJF — vai sempre um endereço de SISTEMA, nunca o do usuário,
 * pra não vazar dado pessoal pra fonte externa. Desde 2026-09-03 é um endereço POR PEDIDO
 * (`certidoes-<hash>@`, sobre o catch-all) e não mais a caixa fixa: é a única correlação capaz de
 * casar o PDF que volta, porque a certidão do CJF não traz documento nenhum. Ver `correlacaoEmail()`.
 */
abstract class CertidaoTrfFonteBase extends FonteCertidaoInfoSimples implements FonteEntregaEmail
{
    /**
     * Endereço ÚNICO por pedido, memorizado pelo documento do alvo.
     *
     * Mesmo arranjo do `TjspDistribuicaoFonteBase`, e pelo mesmo motivo mecânico: `params()` roda
     * ANTES da chamada e `correlacaoEmail()` DEPOIS, e o endereço tem de ser o MESMO nos dois —
     * gerar de novo na leitura gravaria um endereço que o CJF nunca viu.
     *
     * @var array<string, string>
     */
    private array $emailPorDocumento = [];

    /**
     * Entrega assíncrona por e-mail (CJF): correlação p/ casar o PDF que chega na caixa de sistema.
     *
     * 🔴 `email_envio` é a correlação FORTE desta fonte, e é por isso que ele existe aqui. Medido em
     * 2026-09-03 sobre os 29 PDFs parados na quarentena: **o PDF da certidão do CJF não traz CPF nem
     * CNPJ em lugar nenhum** — só o NOME do titular e um código de validação que não conhecemos na
     * hora do pedido. E o assunto do e-mail é genérico ("Certidão Unificada da Justiça Federal").
     *
     * ⚠️ Corrigido em 2026-09-09: o e-mail **não** vem sem corpo — o corpo é uma PARTE `text/html`
     * (por isso `getTextBody()` volta vazio) e ela traz `CPF/CNPJ consultado:` e
     * `Número da solicitação:`. Com o leitor lendo a parte, o casamento por documento voltou a
     * existir nesta origem; o endereço por pedido segue sendo o caminho preferido porque não depende
     * do que o tribunal escreve. Enquanto `params()` mandou a caixa fixa, `pedidoPorEndereco()` não
     * tinha o que casar — e a certidão do pedido #21 chegou 16 s depois do pedido e ficou parada como
     * `sem_match`, com a cliente esperando o prazo de 3 dias vencer. O endereço por pedido só passou
     * a valer de fato em 2026-09-09: até ali o `ImapInboxReader` descartava o `To` da mensagem
     * (`(array)` sobre o `Attribute` do webklex) e `subEnderecoPedido()` era sempre `''`.
     *
     * Com um endereço por pedido a correlação passa a ser exata e independente do que o tribunal
     * escreve. De quebra, a CÓPIA de cortesia das certidões que saem SÍNCRONAS deixa de virar fila:
     * ela chega num sub-endereço sem pedido aberto e o ingestor a ignora (`pedidoPorEndereco()`
     * nulo) em vez de quarentená-la — 27 das 29 linhas paradas eram exatamente isso.
     *
     * `tribunal`/`documento` continuam gravados: servem à leitura humana na fila do operador e ao
     * caminho antigo dos pedidos que já estavam em voo antes desta mudança.
     */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));

        return array_filter([
            'tribunal' => 'trf',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['certidao_codigo'] ?? ''),
            // Só o que a execução REALMENTE mandou. Sem entrada no mapa (pedido nascido antes desta
            // mudança, ou catch-all desligado) fica de fora: gravar um palpite aqui faria o ingestor
            // casar pelo endereço errado, que é pior do que não casar.
            'email_envio' => $this->emailPorDocumento[$doc] ?? '',
        ], fn ($v) => $v !== '');
    }

    public function prazoEmailDias(): int
    {
        // CJF promete ~6h; margem de 3 dias antes de considerar não-entregue.
        return (int) config('consultas.pedidos.email_prazo_dias', 3);
    }

    /**
     * Frases que indicam pedido ACEITO mas ainda não emitido. Note o que NÃO está aqui:
     * "disponibiliza" é a redação de SUCESSO do CJF ("certidão disponibilizada para download") e,
     * como gatilho, marcava certidão real como pendente — o usuário pagava, o CertidaoRegistro
     * pulava o registro e o card ficava pendente pra sempre (não há polling no TRF).
     */
    private const FRASES_PENDENTE = ['andamento', 'aguarde', 'aguardando', 'em processamento', 'por email', 'por e-mail'];

    /** Campos de `detalhes_certidao` cuja presença prova que a certidão SAIU. */
    private const CAMPOS_EMISSAO = ['numero_certidao', 'codigo_validacao', 'normalizado_data_hora_emissao'];

    /**
     * `tipo` da origem: **1 Cível · 2 Criminal · 3 Eleitoral**. É ESCALAR — uma chamada paga por
     * tipo —, logo cada um é uma fonte comercial distinta, exatamente como `CertidaoTrf6FonteBase`
     * faz com `tipo_certidao` e `TcuCniFonteBase` com `tipo_relacao`. Vender "cível e criminal"
     * numa fonte só cobraria uma chamada e entregaria metade do documento.
     */
    abstract protected function tipo(): string;

    public function slug(): string
    {
        return 'tribunal/trf/cert-unificada';
    }

    public function params(array $alvo): array
    {
        return parent::params($alvo) + [
            'tipo' => $this->tipo(),
            // Endereço por pedido, não a caixa fixa: é a única chave que casa o PDF de volta.
            // Ver `correlacaoEmail()`. Segue sendo remetente de SISTEMA — o e-mail do usuário nunca
            // vai à origem.
            'email' => $this->emailDoPedido($alvo),
        ];
    }

    /**
     * Gera e memoriza o endereço deste pedido. Com o catch-all desligado
     * (`advocacia.catchall_pedidos`) `EmailPedidoCertidao::gerar()` devolve a caixa fixa e o
     * comportamento volta a ser o de antes — o pedido continua sendo aceito, só sem correlação
     * exata.
     */
    private function emailDoPedido(array $alvo): string
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));

        return $this->emailPorDocumento[$doc] = EmailPedidoCertidao::gerar();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    protected function mapearSucesso(array $data): array
    {
        // Contrato real do CJF unificado: a certidão é NACIONAL e sai em UMA chamada. No retorno,
        // `detalhes_certidao.tribunais.trfN.conseguiu_emitir_certidao_negativa` só vem populado em
        // UM (ou alguns) TRFs mesmo numa NEGATIVA válida — os demais voltam `[]` (entrada vazia), e
        // QUAIS voltam vazios VARIA por chamada (lote 268: só trf3 vazio; redump minutos depois:
        // trf2..5 vazios) para o MESMO CPF que recebeu certidão "NADA CONSTA" com código de
        // validação. Logo `[]` NÃO é "TRF indisponível" quando a certidão foi emitida — é a estrutura
        // do unificado (só um TRF carrega a flag). Estados:
        //   - algum TRF com {conseguiu_emitir_certidao_negativa:false} → feito REAL → Positiva
        //   - certidão emitida (numero_certidao/codigo_validacao/PDF) e nenhum feito → Negativa,
        //     independentemente das entradas `[]`
        //   - NÃO emitida mas com estrutura de tribunais → INDETERMINADO (defensivo; o CJF é
        //     all-or-nothing: ou emite o PDF, ou cai no assíncrono "Em andamento" abaixo)
        // Bug do lote 268: tratava `[]` como indisponível e rebaixava certidão negativa válida a
        // INDETERMINADO ("parcial, refaça") — falso.
        $detalhes = is_array($data['detalhes_certidao'] ?? null) ? $data['detalhes_certidao'] : [];
        $tribunais = is_array($detalhes['tribunais'] ?? null) ? $detalhes['tribunais'] : [];
        $emitiu = $this->emitiu($data);

        $comFeitos = [];
        $semResposta = 0;
        foreach ($tribunais as $sigla => $trf) {
            $trf = (array) $trf;
            if (! array_key_exists('conseguiu_emitir_certidao_negativa', $trf)) {
                $semResposta++;                                       // região sem resposta (entrada [])
            } elseif (! (bool) $trf['conseguiu_emitir_certidao_negativa']) {
                $comFeitos[] = strtoupper((string) $sigla);            // feito real (false explícito)
            }
        }

        // Certidão negativa COMPLETA sem os CAMPOS_EMISSAO de topo: TODOS os TRFs responderam e
        // nenhum tem feito (todos `conseguiu_emitir_certidao_negativa:true`). Isso É um "nada consta"
        // válido — os números da certidão podem vir só por-tribunal, não no topo. Sem este ramo,
        // `emitiu()` (que exige numero_certidao/codigo_validacao/data no topo) daria false e a
        // certidão regular cairia em INDETERMINADO ("refaça") mesmo o feito estando fechado.
        $negativaCompleta = $tribunais !== [] && $comFeitos === [] && $semResposta === 0;

        $status = match (true) {
            $comFeitos !== [] => 'Positiva',
            $emitiu, $negativaCompleta => 'Negativa',
            $tribunais !== [] => 'INDETERMINADO',
            default => null,
        };

        // Regiões sem resposta só são "indisponíveis" de verdade quando a certidão NÃO saiu (parcial
        // real). Com certidão emitida, `[]` é ruído do unificado → não reportar como indisponível.
        $naoEmitiu = [];
        if ($status === 'INDETERMINADO') {
            foreach ($tribunais as $sigla => $trf) {
                if (! array_key_exists('conseguiu_emitir_certidao_negativa', (array) $trf)) {
                    $naoEmitiu[] = strtoupper((string) $sigla);
                }
            }
        }

        $mensagem = $data['mensagem'] ?? null;

        // Estado ASSÍNCRONO do CJF: o sistema unificado nem sempre emite na hora — às vezes aceita
        // o pedido e entrega a certidão SÓ por e-mail em até 6h (não há protocolo pra pollar nem
        // endpoint de "obter depois"). Sem `tribunais` no retorno e com a frase de "em andamento",
        // marcamos EM_ANDAMENTO (estado pendente, não emitida) em vez de status nulo/silencioso. A
        // mensagem original cita "por e-mail" (que é a caixa de SISTEMA, não a do usuário) — trocamos
        // por uma frase honesta pro usuário; o PDF chega no e-mail de sistema e é repassado (MVP).
        if ($status === null && $tribunais === [] && $this->ehEmAndamento($data)) {
            $status = \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO;
            $mensagem = 'Pedido aceito pelo CJF. A certidão não sai na hora: o sistema unificado a '
                .'entrega por e-mail em até ~6h. O OficialData recebe automaticamente, arquiva o PDF '
                .'em Meus Arquivos e avisa você quando ficar pronta — não é preciso refazer a consulta.';
        }

        // Parcial (INDETERMINADO = certidão NÃO emitida): explicita quais regiões não responderam.
        if ($status === 'INDETERMINADO' && $naoEmitiu !== []) {
            $mensagem = 'A Justiça Federal não emitiu a certidão agora ('.implode(', ', $naoEmitiu)
                .' sem resposta). Refaça a consulta em alguns minutos.';
        }

        $emissao = trim((string) ($detalhes['normalizado_data_hora_emissao'] ?? ''));

        return [
            'status' => $status,
            'certidao_codigo' => $detalhes['numero_certidao'] ?? null,
            'codigo_validacao' => $detalhes['codigo_validacao'] ?? null,
            'emissao_data' => preg_match('#^(\d{2}/\d{2}/\d{4})#', $emissao, $m) ? $m[1] : null,
            'data_validade' => $data['validade_data'] ?? null,
            'tribunais_com_feitos' => $comFeitos,
            'regioes_indisponiveis' => $naoEmitiu,
            'mensagem' => $mensagem,
        ];
    }

    /**
     * Cobertura da certidão unificada, por região — fonte ÚNICA da lista mostrada na vitrine
     * (modal "Cobertura da Justiça Federal", em `consulta/fontes.blade.php`) e do texto curto no
     * card. Medida no PDF real, não na doc do provedor: o comprovante de 25/07/2026 (código
     * `8XWS.E0SK.LO0O.EPUR.VNU1`) traz UMA folha por região e saiu com TRF1, TRF2, TRF4 e TRF5 —
     * TRF3 não respondeu naquela emissão e o TRF6 (Minas Gerais) NUNCA apareceu, coerente com
     * `detalhes_certidao.tribunais` só devolver `trf1..trf5`. Por isso MG entra aqui como região
     * FORA: quem compra achando que cobre o país inteiro paga por uma certidão que não cita MG.
     *
     * @return array<string, array{coberta: bool, nota: string, ufs: list<array{sigla: string, nome: string}>}>
     */
    public static function coberturaPorRegiao(): array
    {
        $ufs = fn (array $pares) => array_map(fn ($sigla, $nome) => ['sigla' => $sigla, 'nome' => $nome], array_keys($pares), $pares);

        return [
            'TRF1' => ['coberta' => true, 'nota' => '', 'ufs' => $ufs([
                'AC' => 'Acre', 'AM' => 'Amazonas', 'AP' => 'Amapá', 'BA' => 'Bahia', 'DF' => 'Distrito Federal',
                'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'PA' => 'Pará', 'PI' => 'Piauí',
                'RO' => 'Rondônia', 'RR' => 'Roraima', 'TO' => 'Tocantins',
            ])],
            'TRF2' => ['coberta' => true, 'nota' => '', 'ufs' => $ufs(['ES' => 'Espírito Santo', 'RJ' => 'Rio de Janeiro'])],
            'TRF3' => ['coberta' => true, 'nota' => '', 'ufs' => $ufs(['MS' => 'Mato Grosso do Sul', 'SP' => 'São Paulo'])],
            'TRF4' => ['coberta' => true, 'nota' => '', 'ufs' => $ufs(['PR' => 'Paraná', 'RS' => 'Rio Grande do Sul', 'SC' => 'Santa Catarina'])],
            'TRF5' => ['coberta' => true, 'nota' => '', 'ufs' => $ufs([
                'AL' => 'Alagoas', 'CE' => 'Ceará', 'PB' => 'Paraíba', 'PE' => 'Pernambuco',
                'RN' => 'Rio Grande do Norte', 'SE' => 'Sergipe',
            ])],
            'TRF6' => [
                'coberta' => false,
                // Nota curta de propósito: é a linha que empurrava o chip de MG para fora da
                // primeira dobra do painel — justo o item que o usuário precisa ver.
                'nota' => 'Criada em 2022 (desmembrada do TRF1), não entra na certidão unificada do CJF.',
                'ufs' => $ufs(['MG' => 'Minas Gerais']),
            ],
        ];
    }

    /**
     * True se o retorno indica pedido aceito mas ainda não emitido (entrega assíncrona por e-mail).
     * Emissão sempre vence a frase: marcar como pendente uma certidão que saiu é caro (cobra, não
     * registra em `certidoes`, não gera validade/alerta e o card fica pendente pra sempre).
     */
    private function ehEmAndamento(array $data): bool
    {
        if ($this->emitiu($data)) {
            return false;
        }

        $mensagem = mb_strtolower((string) ($data['mensagem'] ?? ''));

        foreach (self::FRASES_PENDENTE as $frase) {
            if ($mensagem !== '' && str_contains($mensagem, $frase)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Certidão EMITIDA de verdade = documento com identificador/validação em `detalhes_certidao`.
     * `conseguiu_emitir=true` NÃO basta: no fluxo ASSÍNCRONO do CJF esse flag marca só o pedido
     * ACEITO (entrega por e-mail em ~6h), sem certidão no payload — tratá-lo como emissão gerava
     * "Negativa" falsa + mensagem "aguarde por email" no MESMO card, e o motor não criava o pedido
     * trilha-e-mail (o PDF que chegava caía em `sem_match`). Regressão do lote 270.
     */
    private function emitiu(array $data): bool
    {
        $detalhes = is_array($data['detalhes_certidao'] ?? null) ? $data['detalhes_certidao'] : [];

        foreach (self::CAMPOS_EMISSAO as $campo) {
            if (filled($detalhes[$campo] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
