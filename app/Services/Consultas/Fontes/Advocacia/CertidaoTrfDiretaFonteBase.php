<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Rpa\RpaClient;
use App\Support\CertidaoBadge;
use App\Support\Documento;
use App\Support\EmailPedidoCertidao;

/**
 * Caminho DIRETO da Certidão Unificada da Justiça Federal (CJF): o robô pede no portal oficial em
 * vez de pagar a revenda. O cliente compra `certidao_trf` / `certidao_trf_criminal` e não sabe por
 * onde saiu — quem troca a instância é o {@see \App\Services\Consultas\CaminhoDiretoResolver}.
 *
 * Medido em 2026-09-27 (doc: `docs/provedores/cjf/cjf-certidao-unificada.md`):
 *  - reCAPTCHA v3 DESLIGADO no front; o backend aceita o header vazio. R$ 0 de captcha.
 *  - Borda F5 recusa o POST por HTTP puro e bloqueia o IP depois de poucas recusas; pelo Chrome
 *    da casa, do mesmo IP de datacenter, passou todas as vezes. Por isso é RPA.
 *  - PJ provada nos dois tipos (CNPJ próprio): criminal 5/5 regiões NEGATIVA em 10 s; cível em
 *    20–24 s, PARCIAL (TRF1/3/5 — TRF2 e TRF4 "não foi possível gerar", repetido 2×).
 *  - PF provada em 2026-09-28 (CPF autorizado `08403652178`): cível, criminal e eleitoral, 5/5
 *    regiões cada, PDF em 7–9 s.
 *
 * ## Resultado POR REGIÃO, e a reconsulta das que faltaram
 *
 * O bloco carrega `regioes` — uma linha por TRF com `nada_consta` · `consta` · `nao_emitida` ·
 * `ilegivel` —, e é isso que o card mostra: "INDETERMINADO" sozinho escondia que 3 de 5 regiões
 * já tinham dito "nada consta". A região que faltou não é dada por perdida na hora: o CJF recusa
 * de forma intermitente (o criminal do CNPJ próprio saiu 5/5 às 23:32 e sem TRF4 às 00:21), então
 * o bloco nasce com `complemento.pendente` e o {@see \App\Jobs\ComplementarCertidaoCjfJob} repede
 * SÓ as faltantes horas depois, juntando as folhas novas ao MESMO PDF.
 *
 * ## Diferença de propósito em relação à revenda: região faltante NÃO é "Negativa"
 *
 * {@see CertidaoTrfFonteBase::mapearSucesso()} trata região ausente num PDF emitido como "ruído do
 * unificado" e grava Negativa. O e-mail do próprio CJF desmente: ele LISTA as regiões para as quais
 * "não foi possível gerar a certidão" e manda emitir no site de cada tribunal. Medido nos 30 PDFs
 * mais recentes da revenda: 5 vieram sem uma região e os 5 estão gravados como Negativa. Aqui,
 * região que faltou = INDETERMINADO, com as regiões nomeadas e o PDF parcial entregue — um "nada
 * consta" sobre uma região que ninguém consultou é o erro mais caro que esta família pode cometer.
 */
abstract class CertidaoTrfDiretaFonteBase implements Fonte, FonteDocumentoVigente, FonteEntregaEmail
{
    /** Regiões que a certidão unificada cobre ({@see CertidaoTrfFonteBase::coberturaPorRegiao()}). */
    public const REGIOES = ['TRF-1', 'TRF-2', 'TRF-3', 'TRF-4', 'TRF-5'];

    /**
     * Onde cada TRF emite a própria certidão — o endereço que o CJF devolve em `/orgaos`
     * (`urlCertidaoSiteOrgao`, lido em 2026-09-27) e que ele manda o interessado usar quando a
     * unificada não gera uma região.
     */
    public const SITE_DO_TRF = [
        'TRF1' => 'https://sistemas.trf1.jus.br/certidao/#/',
        'TRF2' => 'https://certidoes.trf2.jus.br/certidoes/#/principal/solicitar',
        'TRF3' => 'https://web.trf3.jus.br/certidao-regional',
        'TRF4' => 'https://www2.trf4.jus.br/trf4/processos/certidao/index.php',
        'TRF5' => 'https://certidoes.trf5.jus.br/certidoes2022/',
    ];

    /** Resultado de uma região no bloco. */
    public const NADA_CONSTA = 'nada_consta';

    public const CONSTA = 'consta';

    public const NAO_EMITIDA = 'nao_emitida';

    public const ILEGIVEL = 'ilegivel';

    /**
     * Endereço de sistema por pedido, memorizado pelo documento: `params()` roda antes da chamada e
     * `correlacaoEmail()` depois, e os dois precisam do MESMO endereço (mesmo arranjo da revenda).
     *
     * @var array<string, string>
     */
    private array $emailPorDocumento = [];

    public function __construct(private ?RpaClient $rpa = null) {}

    /** Chave VENDIDA de que esta é o caminho direto — preço e vitrine são dela. */
    abstract protected function chaveVendida(): string;

    /** `tipo` da API do CJF: `CIV`, `CRIM` ou `ELE`. */
    abstract protected function tipo(): string;

    /** Como o PDF escreve a classe: "CERTIDÃO JUDICIAL CÍVEL" / "CERTIDÃO JUDICIAL CRIMINAL". */
    abstract protected function classeNoPdf(): string;

    public function provider(): string
    {
        return 'rpa_cjf';
    }

    /** Identifica o serviço; não é endpoint de origem (quem navega é o robô). */
    public function slug(): string
    {
        return 'cjf/certidao-unificada';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * 🔴 O preço é do PRODUTO, não do caminho — lido da chave VENDIDA. Declarar zero aqui daria a
     * certidão de graça a todo plano no dia em que o caminho ligasse; gratuidade é decisão comercial
     * e mora em `fontes_inclusas` (mesma regra da `cnd_federal_direta`).
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chaveVendida(), 1.00);
    }

    /**
     * Gate de lançamento + contêiner configurado. Fora de `advocacia.fontes_publicas_liberadas` a
     * troca não acontece e a revenda segue rodando — é também a saída de emergência sem deploy.
     */
    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true)
            && $this->rpa()->configurado();
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->documentoDe($alvo)), [11, 14], true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A Certidão Unificada da Justiça Federal exige o CPF ou o CNPJ do consultado. Nada foi cobrado.';
    }

    public function params(array $alvo): array
    {
        $doc = $this->documentoDe($alvo);

        return [
            'tipo' => $this->tipo(),
            'documento' => $doc,
            // Endereço de SISTEMA, único por pedido. O e-mail do cliente nunca vai à origem.
            'email' => $this->emailPorDocumento[$doc] = EmailPedidoCertidao::gerar(),
        ];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return [];
        }

        // Pedido antecipado em lote: o endereço que foi à origem não é o do último `params()`, e a
        // correlação do PDF tardio tem de usar o que o CJF de fato recebeu.
        if (filled($raw['documento'] ?? null) && filled($raw['email_usado'] ?? null)) {
            $this->emailPorDocumento[(string) $raw['documento']] = (string) $raw['email_usado'];
        }

        if (! ($raw['pdf'] ?? false)) {
            // O SSE não entregou no prazo do gateway: o CJF manda o resultado ao endereço do pedido
            // em até 6 h. O motor abre o pedido por e-mail (`FonteEntregaEmail`) e o ingestor fecha.
            return [$this->chave() => [
                'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
                'mensagem' => 'Pedido aceito pelo CJF. A certidão não saiu na hora: o sistema unificado a '
                    .'entrega por e-mail em até ~6h. O OficialData recebe automaticamente, arquiva o PDF '
                    .'em Meus Arquivos e avisa você quando ficar pronta — não é preciso refazer a consulta.',
                'regioes_indisponiveis' => [],
                'tribunais_com_feitos' => [],
            ]];
        }

        $texto = (string) ($raw['texto'] ?? '');
        $arquivo = trim((string) ($raw['arquivo_rpa'] ?? ''));

        $leitura = $this->leitura($texto);

        return [$this->chave() => $leitura + [
            // Região que o CJF não gerou não é dada por perdida: o `ProcessarConsultaJob` agenda a
            // reconsulta SÓ dela. Com feito achado não há o que completar — o veredito já é esse.
            'complemento' => $leitura['status'] === 'INDETERMINADO' && $leitura['regioes_indisponiveis'] !== []
                // `proxima_em` já na 1ª gravação: sem ele o card prometia "pede de novo sozinho" sem
                // dizer quando (lote 786). É a mesma espera que `ComplementarCertidaoCjfJob::agendar()` usa.
                ? ['pendente' => true, 'tentativas' => 0, 'proxima_em' => now()->addMinutes(\App\Jobs\ComplementarCertidaoCjfJob::ESPERAS_MIN[0])->toIso8601String()]
                : null,
            'certidao_codigo' => preg_match('/N[ºo°]\s*(\d+\/\d{4})/u', $texto, $m) ? $m[1] : null,
            'codigo_validacao' => preg_match('/C[óo]digo de valida[çc][ãa]o:\s*([A-Z0-9]{4}(?:\.[A-Z0-9]{4}){3,4})/u', $texto, $m) ? $m[1] : null,
            'emissao_data' => preg_match('/emitida em:\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto, $m) ? $m[1] : null,
            // A certidão não declara validade (os 90 dias do texto são do CÓDIGO de verificação);
            // a revenda também grava nulo. Validade inventada faz o alerta avisar na data errada.
            'data_validade' => null,
            'arquivo_rpa' => $arquivo !== '' ? $arquivo : null,
            'arquivo_path' => null,
        ]];
    }

    /**
     * Veredito POR REGIÃO, lido na folha de cada uma, e o veredito geral que sai dele.
     *
     * Cada região vira uma linha em `regioes`, com o número e o código de validação DA FOLHA dela:
     * depois de uma reconsulta o PDF junta dois pedidos, e cada folha só se confere no CJF pelo
     * código que ela mesma traz.
     *
     * @return array{status: string, regioes: list<array{sigla: string, resultado: string, certidao_codigo: ?string, codigo_validacao: ?string}>, tribunais_com_feitos: list<string>, regioes_indisponiveis: list<string>, mensagem: ?string}
     */
    public function leitura(string $texto): array
    {
        $folhas = $this->folhasPorRegiao($texto);
        $classe = $this->normalizarTexto($this->classeNoPdf());

        $regioes = [];
        foreach (self::REGIOES as $regiao) {
            $sigla = str_replace('-', '', $regiao);
            $folha = $folhas[$regiao] ?? null;

            $resultado = match (true) {
                $folha === null => self::NAO_EMITIDA,
                // O TJMG já entregou cível no lugar de criminal com a mesma resposta de sucesso:
                // folha de outra classe não é veredito sobre a classe pedida.
                ! str_contains($folha, $classe) => self::ILEGIVEL,
                str_contains($folha, 'NAO CONSTAM') => self::NADA_CONSTA,
                (bool) preg_match('/\bCONSTAM\b/', $folha) => self::CONSTA,
                default => self::ILEGIVEL,
            };

            $regioes[] = [
                'sigla' => $sigla,
                'resultado' => $resultado,
                'certidao_codigo' => $folha !== null && preg_match('/N[ºO°]\s*(\d+\/\d{4})/u', $folha, $m) ? $m[1] : null,
                'codigo_validacao' => $folha !== null && preg_match('/CODIGO DE VALIDACAO:\s*([A-Z0-9]{4}(?:\.[A-Z0-9]{4}){3,4})/u', $folha, $m) ? $m[1] : null,
            ];
        }

        $siglasCom = fn (string ...$resultados) => array_values(array_map(
            fn ($r) => $r['sigla'],
            array_filter($regioes, fn ($r) => in_array($r['resultado'], $resultados, true)),
        ));

        $comFeitos = $siglasCom(self::CONSTA);
        $negativas = $siglasCom(self::NADA_CONSTA);
        $faltantes = $siglasCom(self::NAO_EMITIDA, self::ILEGIVEL);

        $status = match (true) {
            // Feito achado em qualquer região é evidência, e vence a ausência das outras.
            $comFeitos !== [] => 'Positiva',
            $faltantes === [] => 'Negativa',
            default => 'INDETERMINADO',
        };

        return [
            'status' => $status,
            'regioes' => $regioes,
            'tribunais_com_feitos' => $comFeitos,
            'regioes_indisponiveis' => $faltantes,
            'mensagem' => $this->resumo($comFeitos, $negativas, $faltantes),
        ];
    }

    /**
     * A frase do card, dita como gente diria — o que foi achado, o que está limpo e o que falta.
     *
     * @param  list<string>  $comFeitos
     * @param  list<string>  $negativas
     * @param  list<string>  $faltantes
     */
    protected function resumo(array $comFeitos, array $negativas, array $faltantes): ?string
    {
        $frases = [];

        if ($comFeitos !== []) {
            $frases[] = 'Constam processos no '.self::enumerar($comFeitos).'.';
        }

        if ($negativas !== [] && ($comFeitos !== [] || $faltantes !== [])) {
            $frases[] = 'Nada consta no '.self::enumerar($negativas).'.';
        }

        if ($faltantes !== []) {
            $frases[] = 'O CJF não emitiu a certidão do '.self::enumerar($faltantes).' desta vez.';
        }

        return $frases === [] ? null : implode(' ', $frases);
    }

    /**
     * Bloco de quando o CJF não emitiu NENHUMA região (recusa por e-mail, sem PDF): as cinco linhas
     * "sem certidão" já encerradas, para o card mostrar o site de cada TRF em vez de prometer espera.
     */
    public static function blocoNenhumaRegiao(): array
    {
        $siglas = array_map(fn ($r) => str_replace('-', '', $r), self::REGIOES);

        return [
            'status' => 'INDETERMINADO',
            'regioes' => array_map(fn ($s) => ['sigla' => $s, 'resultado' => self::NAO_EMITIDA, 'certidao_codigo' => null, 'codigo_validacao' => null], $siglas),
            'regioes_indisponiveis' => $siglas,
            'tribunais_com_feitos' => [],
            'complemento' => ['pendente' => false, 'tentativas' => 0],
        ];
    }

    /** "TRF1", "TRF1 e TRF3", "TRF1, TRF3 e TRF4". */
    public static function enumerar(array $siglas): string
    {
        $siglas = array_values($siglas);
        $ultima = array_pop($siglas);

        return $siglas === [] ? (string) $ultima : implode(', ', $siglas).' e '.$ultima;
    }

    /**
     * Texto de cada folha, indexado pela sigla da região (`TRF-1`…), já sem acento e em caixa alta.
     * A mesma região pode ocupar mais de uma página; as folhas dela são concatenadas.
     *
     * @return array<string, string>
     */
    protected function folhasPorRegiao(string $texto): array
    {
        $t = $this->normalizarTexto($texto);
        $partes = preg_split('/(TRIBUNAL REGIONAL FEDERAL DA (\d)\s*[ªºAO°]?\s*REGIAO)/u', $t, -1, PREG_SPLIT_DELIM_CAPTURE);

        $folhas = [];
        // [antes, cabeçalho, dígito, corpo, cabeçalho, dígito, corpo, …]
        for ($i = 1; $i + 2 < count($partes); $i += 3) {
            $regiao = 'TRF-'.$partes[$i + 1];
            $folhas[$regiao] = ($folhas[$regiao] ?? '').' '.($partes[$i + 2] ?? '');
        }
        ksort($folhas);

        return $folhas;
    }

    private function normalizarTexto(string $t): string
    {
        $t = mb_strtoupper($t);
        $t = strtr($t, ['Ã' => 'A', 'Á' => 'A', 'Â' => 'A', 'À' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ç' => 'C']);

        return (string) preg_replace('/\s+/u', ' ', $t);
    }

    /** Mesmo contrato da revenda: é por `email_envio` que o PDF tardio casa de volta. */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = $this->documentoDe($alvo);

        return array_filter([
            'tribunal' => 'trf',
            'documento' => $doc,
            'email_envio' => $this->emailPorDocumento[$doc] ?? '',
        ], fn ($v) => $v !== '');
    }

    public function prazoEmailDias(): int
    {
        return (int) config('consultas.pedidos.email_prazo_dias', 3);
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    /** Só registra o que TEM arquivo: pedido sem PDF não é documento vigente. */
    public function blocoCertidao(array $bloco): array
    {
        if (blank($bloco['arquivo_path'] ?? null)) {
            return [];
        }

        return $bloco + ['comprovante_arquivo' => $bloco['arquivo_path']];
    }

    /** Onde o contêiner deixou o PDF, relativo a `storage/app`. */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    private function documentoDe(array $alvo): string
    {
        return (string) Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
    }

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }
}
