<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Dto\SancaoCguConsultaV1;
use App\Services\Consultas\PortalTransparencia\ComprovanteOficialCgu;
use App\Services\Consultas\PortalTransparencia\EndpointCgu;
use App\Services\Consultas\PortalTransparencia\PortalTransparenciaTradutor;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Portal da Transparência (CGU) — API oficial de dados abertos, no lugar da revenda InfoSimples
 * das 4 fontes de sanção (CEIS, CNEP, CEPIM, leniência). Contrato medido:
 * `docs/provedores/cgu/portal-transparencia.md` (§2 endpoints e param do alvo, §4 shapes).
 *
 * 🔴 A API NÃO valida a entrada: documento inválido, param errado ou ausente devolvem `200` + a
 * primeira página GLOBAL do acervo (sanções de terceiros). Guard em duas camadas: valida 11/14
 * dígitos ANTES da chamada, e confere registro a registro que o documento bate com o alvo —
 * divergiu → `fatal`, nunca Positiva.
 *
 * 🔴 Sem fallback. Falha do caminho nativo → `retry` billable:false. Nunca entrega lista parcial.
 */
class PortalTransparenciaProvider implements ConsultaProvider
{
    public function __construct(
        private PortalTransparenciaTradutor $tradutor = new PortalTransparenciaTradutor,
        private ?ComprovanteOficialCgu $comprovante = null,
    ) {}

    public function nome(): string
    {
        return 'portal_transparencia';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $endpoint = EndpointCgu::deSlug($slug);

        if ($endpoint === null) {
            return $this->retry("slug fora do mapa do Portal da Transparência: {$slug}");
        }

        $safra = $endpoint === EndpointCgu::GARANTIA_SAFRA;
        if ($safra) {
            $codigo = $params['codigo'] ?? $params['nis'] ?? $params['cpf'] ?? $params['documento'] ?? '';
            $doc = preg_replace('/\D/', '', (string) $codigo);
            $valido = strlen($doc) === 11;
        } else {
            $consulta = SancaoCguConsultaV1::de($params);
            $doc = $consulta->documento;
            $valido = $consulta->documentoValido()
                && ($endpoint->aceitaCpf() || strlen($doc) === 14)
                && (! $endpoint->apenasCpf() || strlen($doc) === 11);
        }

        if (! $valido) {
            return new RespostaProvider(
                'fatal', 422, ['_faltando' => 'documento'],
                $safra ? 'Informe um CPF ou NIS com 11 dígitos.'
                    : 'A consulta de sanção não foi feita: o alvo veio sem CPF/CNPJ válido para esta fonte. O valor volta ao seu saldo.',
                billable: false, price: 0.0,
            );
        }

        $chave = trim((string) config('consultas.providers.portal_transparencia.api_key', ''));
        if ($chave === '') {
            return $this->retry('PORTAL_TRANSPARENCIA_API_KEY ausente');
        }

        $base = rtrim((string) config('consultas.providers.portal_transparencia.base_url', 'https://api.portaldatransparencia.gov.br/api-de-dados'), '/');
        $timeout = (int) config('consultas.providers.portal_transparencia.timeout', 30);
        $pausaMs = (int) config('consultas.providers.portal_transparencia.pausa_ms', 250);
        $teto = (int) config('consultas.providers.portal_transparencia.max_registros', 2000);

        $itens = [];
        $paginas = [];
        $tamanhoPagina = null;
        $assinaturaAnterior = null;
        $truncado = false;

        for ($pagina = 1; ; $pagina++) {
            try {
                $resp = $this->fazerGet($base, $endpoint, $doc, $pagina, $timeout);
            } catch (\Throwable $e) {
                return $this->retryPagina($pagina, 'exceção: '.$e->getMessage());
            }

            if (in_array($resp->status(), [401, 403, 429], true)) {
                if (in_array($resp->status(), [403, 429], true)) {
                    usleep(((int) config('consultas.providers.portal_transparencia.backoff_ms', 1200)) * 1000); // 1 backoff curto
                    try {
                        $resp = $this->fazerGet($base, $endpoint, $doc, $pagina, $timeout);
                    } catch (\Throwable $e) {
                        return $this->retryPagina($pagina, 'exceção no backoff: '.$e->getMessage());
                    }
                }

                if (in_array($resp->status(), [401, 403, 429], true)) {
                    return $this->retryPagina($pagina, 'HTTP '.$resp->status().' (auth/rate-limit)');
                }
            }

            if (! $resp->successful() || ($safra && $resp->status() !== 200)) {
                return $this->retryPagina($pagina, 'HTTP '.$resp->status());
            }

            // Procedência ANTES de interpretar o corpo: o que prova a consulta são os bytes que
            // chegaram, não a lista que deduzimos deles.
            $paginas[] = $this->procedenciaDaPagina($base, $endpoint, $doc, $pagina, $resp);

            $lote = $resp->json();
            // JSON associativo transforma {} e {"0":...} em arrays PHP. Só [] é
            // a lista vazia oficial; um objeto não comprova ausência nem fim de paginação.
            if (! is_array(json_decode($resp->body())) || ! is_array($lote) || ! array_is_list($lote)) {
                return $this->retryPagina($pagina, 'corpo não é uma lista JSON');
            }

            // Guard de match do alvo: TODO item tem de bater. Divergiu = param ignorado pela API.
            foreach ($lote as $item) {
                if ($safra && ! $this->tradutor->pagamentoValido($item)) {
                    return $this->retryPagina($pagina, 'pagamento com formato desconhecido');
                }

                if (! $this->itemBateComAlvo($endpoint, (array) $item, $doc)) {
                    return new RespostaProvider(
                        'fatal', 422, ['_motivo' => 'registro divergente do alvo'],
                        'A fonte devolveu um registro que não corresponde ao documento consultado. '
                            .'A consulta não foi considerada e o valor volta ao seu saldo.',
                        billable: false, price: 0.0,
                    );
                }
            }

            $qtd = count($lote);

            if ($pagina === 1 && $qtd === 0) {
                $vazio = ['data' => [], 'data_count' => 0];
                if ($safra) {
                    // O Portal recebe CPF e NIS no mesmo campo. Só guardamos o tipo escolhido.
                    $vazio['_tipo_documento'] = $params['_tipo_documento'] ?? (isset($params['nis']) ? 'NIS' : 'CPF');
                }

                return new RespostaProvider(
                    'nao_encontrado', 200, $vazio,
                    'Nada consta para este documento.', billable: false, price: 0.0,
                    // 🔴 A Negativa precisa da procedência TANTO QUANTO a Positiva: é o desfecho em
                    // que não há registro nenhum para tabelar, então a página da origem é a única
                    // evidência de que a pergunta foi feita e a resposta veio vazia.
                    paginas: $paginas,
                );
            }

            // Origem que IGNORA `pagina` repete a página anterior (medido na revenda: `pagina=2`
            // devolveu os mesmos 15 itens). A relação real termina na página anterior — não faz
            // merge desta, nem afirma um total inflado por duplicatas que passariam no guard.
            $assinatura = md5(serialize($lote));
            if ($assinaturaAnterior !== null && $assinatura === $assinaturaAnterior) {
                if ($safra) {
                    return $this->retryPagina($pagina, 'página de pagamentos repetida');
                }

                break;
            }
            $assinaturaAnterior = $assinatura;

            // Tamanho de página vem da página 1: o page size da CGU não é medido por endpoint, e
            // um `$qtd < 15` fixo venderia uma página-1-de-10 legítima como relação completa.
            $tamanhoPagina ??= $qtd;

            $itens = array_merge($itens, $lote);

            if (count($itens) >= $teto) {
                $itens = array_slice($itens, 0, $teto);
                $truncado = true;
                break;
            }

            // Parada: página vazia, ou menor que a página 1 (última página da relação).
            if ($qtd === 0 || $qtd < $tamanhoPagina) {
                break;
            }

            if ($pausaMs > 0) {
                usleep($pausaMs * 1000);
            }
        }

        $envelope = $this->tradutor->paraEnvelope($slug, $itens, $doc, $truncado);

        // 🔴 O comprovante OFICIAL — a página de detalhe do portal, impressa pelo contêiner de RPA.
        // Só no POSITIVO, e só porque ali a página existe: não há, no portal, tela que afirme
        // "este CPF não está no cadastro". Ver `ComprovanteOficialCgu`. Best-effort: `null` deixa a
        // fonte com o comprovante sintético, que é o que ela já tinha.
        $arquivo = $safra || $itens === []
            ? null
            : $this->comprovante()->paraSancao(
                $endpoint->chaveFonte(),
                $this->nomesSancionados($endpoint, $itens),
                $doc,
                $endpoint->chaveFonte().'-'.$doc,
            );

        if ($arquivo !== null) {
            $envelope['arquivo_rpa'] = $arquivo;
        }

        // 🔴 `billable`/`price` são o custo do PROVEDOR, não o preço de venda — o
        // `RegistroCustoProvedor` grava `custo_reais = price` sempre que `billable === true`, e a
        // CGU não fatura nada. Declarar o preço da fonte aqui inventaria R$ 1,00 de gasto por
        // consulta em `provedor_custos`. Mesma declaração dos outros gratuitos (`SiamProvider`,
        // `DataJudProvider`, `RfbDumpProvider`). O que o cliente paga continua vindo de
        // `Fonte::custoCreditos()`, que não passa por aqui.
        return new RespostaProvider(
            'sucesso', 200, $envelope, null,
            billable: false,
            price: 0.0,
            paginas: $paginas,
        );
    }

    /**
     * Procedência de UMA chamada da varredura: de onde veio, com quê, e o hash do que voltou.
     *
     * Existe porque a CGU não emite documento: o comprovante é nosso, e sem isto ele seria a nossa
     * palavra sobre o que a API respondeu. Pior — o código de conferência do PDF deriva do SHA-256
     * da origem (`ComprovanteArquivador::assinaturaDaOrigem`), então com a procedência vazia ele
     * regride para identificadores fixos e sai IGUAL em duas consultas do mesmo alvo no mesmo dia.
     *
     * 🔴 `params` NUNCA leva a `chave-api-dados` — ela vai por header e é credencial nossa; o
     * comprovante é um documento que o cliente arquiva, anexa a parecer e encaminha a terceiro.
     *
     * @return array<string, mixed>
     */
    private function procedenciaDaPagina(
        string $base,
        EndpointCgu $endpoint,
        string $doc,
        int $pagina,
        Response $resp,
    ): array {
        $corpo = $resp->body();

        return [
            'titulo' => 'Portal da Transparência: '.$endpoint->path().' (página '.$pagina.')',
            'url' => "{$base}/{$endpoint->path()}",
            'metodo' => 'GET',
            'params' => [$endpoint->paramAlvo() => $doc, 'pagina' => $pagina],
            'http' => $resp->status(),
            'bytes' => strlen($corpo),
            'sha256' => hash('sha256', $corpo),
            // A origem é uma API: o que se arquiva é o JSON cru, não uma tela. `formato` é o que
            // impede o job de captura de tentar fotografar isto e chamá-lo de "tela da origem".
            'formato' => 'json',
            'corpo' => $corpo,
        ];
    }

    /** GET único da varredura — 1 ponto de verdade para os headers, o path e os params por alvo. */
    private function fazerGet(string $base, EndpointCgu $endpoint, string $doc, int $pagina, int $timeout): Response
    {
        return Http::timeout($timeout)
            ->withHeaders(['chave-api-dados' => trim((string) config('consultas.providers.portal_transparencia.api_key', ''))])
            ->acceptJson()
            ->get("{$base}/{$endpoint->path()}", [
                $endpoint->paramAlvo() => $doc,
                'pagina' => $pagina,
            ]);
    }

    /** @param array<string,mixed> $item */
    private function itemBateComAlvo(EndpointCgu $endpoint, array $item, string $doc): bool
    {
        $so = fn ($v) => preg_replace('/\D/', '', (string) $v);

        return match ($endpoint->familia()) {
            'garantia_safra' => ($item['beneficiarioSafra']['nis'] ?? null) === $doc
                || $so($item['beneficiarioSafra']['cpfFormatado'] ?? '') === $doc
                || $this->miolosCpfBatem($item['beneficiarioSafra']['cpfFormatado'] ?? '', $doc),
            'ceis_cnep' => in_array($doc, [
                $so($item['pessoa']['cnpjFormatado'] ?? ''),
                $so($item['pessoa']['cpfFormatado'] ?? ''),
            ], true),
            'cepim' => $so($item['pessoaJuridica']['cnpjFormatado'] ?? '') === $doc,
            'leniencia' => in_array($doc, array_map(
                fn ($s) => $so($s['cnpj'] ?? ''),
                (array) ($item['sancoes'] ?? []),
            ), true),
            // 🔴 CEAF mascara o CPF na resposta (`***.435.151-**`) mesmo no item POSITIVO — não
            // dá pra conferir o documento INTEIRO como nas demais famílias. Só o miolo (dígitos
            // 4-9) fica visível; é a única verificação possível sem o CPF completo na origem.
            'ceaf' => $this->miolosCpfBatem($item['pessoa']['cpfFormatado'] ?? '', $doc),
        };
    }

    /**
     * Nomes dos sancionados, como a origem os publicou — a chave com que o PORTAL é pesquisado.
     *
     * A API e o portal não compartilham identificador (a API dá `id`/`pessoa.id`, o portal usa
     * `skSancao`), então o par (nome, documento) é a única ponte. Cada família guarda o nome num
     * lugar; nome vazio simplesmente não entra, e sem nome nenhum não há comprovante oficial.
     *
     * @param  list<mixed>  $itens
     * @return list<string>
     */
    private function nomesSancionados(EndpointCgu $endpoint, array $itens): array
    {
        $nomes = [];

        foreach ($itens as $item) {
            $item = (array) $item;

            $nome = match ($endpoint->familia()) {
                'ceaf' => $item['pessoa']['nome'] ?? $item['punicao']['nomePunido'] ?? null,
                'cepim' => $item['pessoaJuridica']['nome'] ?? $item['pessoaJuridica']['razaoSocialReceita'] ?? null,
                default => $item['pessoa']['nome'] ?? $item['pessoa']['razaoSocialReceita'] ?? $item['nomeInformado'] ?? null,
            };

            if (is_string($nome) && trim($nome) !== '') {
                $nomes[] = trim($nome);
            }
        }

        return array_values(array_unique($nomes));
    }

    private function comprovante(): ComprovanteOficialCgu
    {
        return $this->comprovante ??= app(ComprovanteOficialCgu::class);
    }

    /** Compara só os dígitos 4-9 do CPF (posição 3, 6 dígitos) contra a máscara `***.NNN.NNN-**`. */
    private function miolosCpfBatem(string $mascarado, string $doc): bool
    {
        $miolo = preg_replace('/\D/', '', $mascarado);

        return strlen($doc) === 11 && strlen($miolo) === 6 && substr($doc, 3, 6) === $miolo;
    }

    private function retry(string $motivo): RespostaProvider
    {
        return new RespostaProvider('retry', 0, ['_motivo' => $motivo],
            'A consulta ao Portal da Transparência está temporariamente indisponível. O valor não foi cobrado.',
            billable: false, price: 0.0);
    }

    /** Falha numa página > 1 nunca vira lista parcial — descarta tudo. */
    private function retryPagina(int $pagina, string $motivo): RespostaProvider
    {
        return $this->retry("página {$pagina}: {$motivo}");
    }
}
