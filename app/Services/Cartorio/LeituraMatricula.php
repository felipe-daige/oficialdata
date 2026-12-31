<?php

namespace App\Services\Cartorio;

use App\Support\Cartorio\EmissaoMatricula;
use App\Support\Cnpj;
use App\Support\Cpf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Leitura da matrícula por IA — o PDF que a conta já comprou vira dono atual, cadeia de donos e
 * ônus, cada item amarrado ao ATO do registro. Spec: docs/produtos/leitura-matricula.md §5.
 *
 * Irmão de `LeituraAssistida` (dossiê) e `LeituraRelatorio` (R1/R4), que não são tocados. A
 * diferença que muda o desenho: aqui não há payload de texto para conferir. O PDF do RI Digital é
 * IMAGEM escaneada sem camada de texto (medido em 2026-08-11), então o documento vai ao modelo
 * como arquivo, e a trava de números confere cada número longo contra o `trecho` que o próprio
 * item copiou do documento.
 *
 * 🔴 Regras que não se quebram:
 *
 * 1. **Nunca chama cartório.** Lê bytes do disco `local`; o único gasto é o Gemini.
 * 2. **Item sem `ato` não entra.** O cliente confere cada item no ato indicado; sem ato não há
 *    o que conferir.
 * 3. **Número fora do trecho cai** e soma em `recusados`. CPF/CNPJ com DV inválido vira
 *    "ilegível no documento", nunca corrigido.
 * 4. **Alertas são regra PHP** (`alertas()`), nunca texto do modelo.
 * 5. **Nunca "livre de ônus".** Sem ônus em vigor a frase é a de `SEM_ONUS`.
 */
class LeituraMatricula
{
    public const STATUS_CONCLUIDA = 'concluida';

    public const STATUS_ILEGIVEL = 'ilegivel';

    public const STATUS_FALHOU = 'falhou';

    public const SEM_ONUS = 'Não identificamos ônus em vigor neste documento. Confira os atos no PDF.';

    public const RESSALVA = 'Leitura automática do documento do cartório. Confira cada item no ato indicado. Só a certidão do cartório tem fé pública.';

    public const RESSALVA_VISUALIZACAO = 'Este documento é uma visualização, sem fé pública.';

    public const FORMAS = [
        'compra_e_venda' => 'Compra e venda',
        'heranca_partilha' => 'Herança/partilha',
        'doacao' => 'Doação',
        'arrematacao' => 'Arrematação',
        'adjudicacao' => 'Adjudicação',
        'integralizacao' => 'Integralização de capital',
        'outra' => 'Outra',
    ];

    public const TIPOS_ONUS = [
        'penhora' => 'Penhora',
        'hipoteca' => 'Hipoteca',
        'alienacao_fiduciaria' => 'Alienação fiduciária',
        'usufruto' => 'Usufruto',
        'indisponibilidade' => 'Indisponibilidade',
        'arresto' => 'Arresto',
        'sequestro' => 'Sequestro',
        'inalienabilidade' => 'Cláusula de inalienabilidade',
        'impenhorabilidade' => 'Cláusula de impenhorabilidade',
        'incomunicabilidade' => 'Cláusula de incomunicabilidade',
        'servidao' => 'Servidão',
        'acao_averbada' => 'Ação averbada',
        // Promessa de compra e venda REGISTRADA dá direito real ao promitente comprador (CC art.
        // 1.417): para quem vai comprar do dono, é impedimento (matrícula 8.990 de Piraju, R.01).
        'compromisso_compra_venda' => 'Compromisso de compra e venda registrado',
        'outro' => 'Outro',
    ];

    /**
     * Versão do formato da leitura, gravada em `leitura.versao_esquema`. A 2 (14/12/2026) trouxe estado civil,
     * regime de bens e cônjuge de cada dono atual; leitura sem a chave é da versão 1.
     */
    /** O mínimo que os relatórios aceitam sem reler (o cônjuge entrou na 2). Subir aqui relê, com IA, toda leitura antiga. */
    public const VERSAO_ESQUEMA = 2;

    /**
     * O esquema que as leituras novas gravam. A 3 (22/12/2026) trouxe área do terreno, área construída e tipo, que só
     * o "Meu imóvel está regular?" exige: ele relê a leitura antiga, os outros a usam como está.
     */
    public const VERSAO_ATUAL = 3;

    /** Tipo do imóvel na matrícula (esquema 3, 22/12/2026): o que a conferência com o CIB compara. */
    public const TIPOS_IMOVEL = ['terreno', 'casa', 'apartamento', 'sala', 'loja', 'galpao', 'rural', 'vaga', 'outro'];

    /** Abaixo disso o número é ordinal ou data curta, não documento nem valor (mesma régua do dossiê). */
    private const DIGITOS_MINIMOS = 4;

    private const TRECHO_MAX = 200;

    private const TRECHO_IMOVEL_MAX = 600;

    /** Campos que a trava NÃO confere: o próprio trecho e datas (o modelo normaliza a grafia). */
    private const CAMPOS_SEM_TRAVA = ['trecho', 'trecho_valor', 'ato', 'ato_cancelamento', 'data', 'data_aquisicao', 'data_cancelamento', 'tipo', 'forma', 'forma_aquisicao'];

    public function configurado(): bool
    {
        return trim((string) config('services.'.$this->provedor().'.key', '')) !== '';
    }

    /** O provedor sai do nome do modelo: `gpt-*`/`o*` é OpenAI, o resto é Gemini. */
    public function provedor(): string
    {
        return preg_match('/^(gpt-|o\d)/', $this->modelo()) === 1 ? 'openai' : 'gemini';
    }

    /** Conta que pagou a leitura, para o ledger de custos do provedor (`provedor_custos`). */
    private ?int $contaCusto = null;

    private string $origemCusto = 'leitura_matricula';

    public function paraConta(?int $accountId, string $origem = 'leitura_matricula'): static
    {
        $this->contaCusto = $accountId;
        $this->origemCusto = $origem;

        return $this;
    }

    /**
     * Grava o que a chamada custou no ledger de provedores — é dele que sai o saldo derivado da
     * OpenAI em /app/admin/provedores. Best-effort, como todo o ledger: falha de contabilidade
     * nunca derruba a leitura que já foi paga.
     *
     * @param  array<string,mixed>  $medicao
     */
    private function registrarCusto(array $medicao): void
    {
        $custo = (float) ($medicao['custo_reais'] ?? 0);
        if ($custo <= 0) {
            return;
        }

        try {
            $registro = app(\App\Services\Provedores\RegistroCustoProvedor::class);
            $registro->contexto($this->origemCusto, null, $this->contaCusto);
            $registro->fonte('leitura_matricula');
            $registro->registrar(
                $this->provedor(),
                ($this->provedor() === 'openai' ? 'responses/' : 'generateContent/').$this->modelo(),
                'leitura_matricula',
                new \App\Services\Consultas\Dto\RespostaProvider(status: 'sucesso', httpCode: 200, raw: [], billable: true, price: round($custo, 4)),
            );
            $registro->esquecerContexto();
        } catch (\Throwable $e) {
            Log::warning('Custo da leitura da matrícula não foi para o ledger', ['erro' => $e->getMessage()]);
        }
    }

    /** Troca de modelo só para medir (`matricula:ler-smoke --modelo=`); nunca em produção. */
    private ?string $modeloForcado = null;

    public function comModelo(?string $modelo): static
    {
        $this->modeloForcado = $modelo !== null && trim($modelo) !== '' ? trim($modelo) : null;

        return $this;
    }

    public function modelo(): string
    {
        return (string) ($this->modeloForcado ?: config('cartorio.leitura_matricula.modelo') ?: config('services.gemini.model', 'gemini-3.6-flash'));
    }

    /**
     * @return array{status: string, leitura: ?array<string,mixed>, recusados: int, motivo: ?string, medicao: array<string,mixed>}
     */
    public function ler(string $arquivoPath): array
    {
        $medicao = ['modelo' => null, 'tokens_entrada' => 0, 'tokens_saida' => 0, 'custo_reais' => 0.0, 'segundos' => 0.0, 'paginas' => null, 'bytes' => null, 'sem_ato' => 0];
        $disco = Storage::disk('local');

        if ($arquivoPath === '' || str_contains($arquivoPath, '..') || ! $disco->exists($arquivoPath)) {
            return $this->saida(self::STATUS_FALHOU, null, 0, 'O documento arquivado não foi encontrado.', $medicao);
        }

        $bytes = (int) $disco->size($arquivoPath);
        $medicao['bytes'] = $bytes;
        $longa = 'Matrícula longa demais para uma leitura confiável.';

        if ($bytes > (int) config('cartorio.leitura_matricula.max_bytes', 15 * 1024 * 1024)) {
            return $this->saida(self::STATUS_ILEGIVEL, null, 0, $longa, $medicao);
        }

        $conteudo = (string) $disco->get($arquivoPath);
        $paginas = $this->paginas($disco->path($arquivoPath), $conteudo);
        $medicao['paginas'] = $paginas;

        if ($paginas !== null && $paginas > (int) config('cartorio.leitura_matricula.max_paginas', 40)) {
            return $this->saida(self::STATUS_ILEGIVEL, null, 0, $longa, $medicao);
        }

        if (! $this->configurado()) {
            return $this->saida(self::STATUS_FALHOU, null, 0, 'Leitura por IA não configurada.', $medicao);
        }

        $inicio = microtime(true);
        $respostas = $this->chamarVarias(base64_encode($conteudo));
        $medicao['segundos'] = round(microtime(true) - $inicio, 1);
        $medicao['modelo'] = $this->modelo();
        $medicao['leituras'] = count($respostas);

        if ($respostas === []) {
            return $this->saida(self::STATUS_FALHOU, null, 0, 'O serviço de leitura não respondeu.', $medicao);
        }

        foreach ($respostas as $r) {
            foreach (['tokens_entrada', 'tokens_saida', 'custo_reais'] as $k) {
                $medicao[$k] += $r['medicao'][$k] ?? 0;
            }
        }
        $medicao['custo_reais'] = round((float) $medicao['custo_reais'], 4);
        $this->registrarCusto($medicao);

        // Cada leitura passa pelas MESMAS travas sozinha; só o que sobreviveu entra na fusão.
        $validas = [];
        $motivoIlegivel = null;
        $foraDoEsquema = false;
        foreach ($respostas as $r) {
            $bruto = $r['conteudo'];
            if (! $this->dentroDoEsquema($bruto)) {
                Log::warning('Leitura da matrícula fora do esquema', ['bruto' => mb_substr((string) json_encode($bruto, JSON_UNESCAPED_UNICODE), 0, 1500)]);
                $foraDoEsquema = true;

                continue;
            }
            if (($bruto['legivel'] ?? false) !== true) {
                $motivoIlegivel ??= trim((string) ($bruto['motivo_ilegivel'] ?? '')) ?: 'Documento ilegível.';

                continue;
            }
            [$l, $rec, $sem] = $this->limpar($bruto);
            $validas[] = ['leitura' => $l, 'recusados' => $rec, 'sem_ato' => $sem, 'bruto' => $bruto];
        }

        if ($validas === []) {
            return $motivoIlegivel !== null && ! $foraDoEsquema
                ? $this->saida(self::STATUS_ILEGIVEL, null, 0, mb_substr($motivoIlegivel, 0, 300), $medicao)
                : $this->saida(self::STATUS_FALHOU, null, 0, 'Resposta da leitura fora do formato esperado.', $medicao);
        }

        $leitura = self::extinguirPelaConsolidacao(self::completarQualificados(self::mesclar(array_column($validas, 'leitura'))));
        $recusados = (int) min(array_column($validas, 'recusados'));
        $medicao['sem_ato'] = (int) min(array_column($validas, 'sem_ato'));
        // Só para o smoke (`--bruto`): o que o modelo devolveu antes das travas. Não é gravado.
        $medicao['bruto'] = $validas[0]['bruto'];

        $atos = count($leitura['cadeia']) + count($leitura['onus_vigentes']) + count($leitura['onus_cancelados'])
            + count(array_filter($leitura['proprietarios_atuais'], fn ($p) => ($p['ato'] ?? '') !== ''));

        if ($atos === 0) {
            return $this->saida(self::STATUS_ILEGIVEL, null, $recusados, 'Nenhum ato do registro foi identificado no documento.', $medicao);
        }

        $texto = EmissaoMatricula::texto($disco->path($arquivoPath));
        $ultimo = EmissaoMatricula::ultimoAto($leitura);
        $leitura['documento'] = $texto !== '' ? EmissaoMatricula::extrair($texto, $ultimo)
            : EmissaoMatricula::doEscaneado(array_column($validas, 'bruto'), $ultimo);
        $leitura['versao_esquema'] = self::VERSAO_ATUAL;

        return $this->saida(self::STATUS_CONCLUIDA, $leitura, $recusados, null, $medicao);
    }

    /** Preserva o par que gerou o alerta, mesmo quando o identificador do ato se repete. */
    public static function transmissoesAposConstricao(array $leitura): \Generator
    {
        $cadeia = (array) ($leitura['cadeia'] ?? []);
        $vigentes = (array) ($leitura['onus_vigentes'] ?? []);
        $cancelados = (array) ($leitura['onus_cancelados'] ?? []);

        // Venda depois de penhora/indisponibilidade que ainda valia na data da venda.
        foreach (array_merge($vigentes, $cancelados) as $onus) {
            if (! in_array($onus['tipo'] ?? '', ['penhora', 'indisponibilidade', 'arresto', 'sequestro'], true)) {
                continue;
            }
            $inicio = self::data($onus['data'] ?? null);
            if ($inicio === null) {
                continue;
            }
            $fim = self::data($onus['data_cancelamento'] ?? null);

            foreach ($cadeia as $t) {
                $quando = self::data($t['data'] ?? null);
                if ($quando !== null && $quando->greaterThan($inicio) && ($fim === null || $quando->lessThan($fim))) {
                    yield [$onus, $t];
                }
            }
        }
    }

    /**
     * Alertas do §2.6, regra pura sobre a leitura validada. O modelo não escreve alerta.
     *
     * @param  array<string,mixed>  $leitura
     * @return list<array{codigo: string, nivel: string, texto: string, atos: list<string>}>
     */
    public function alertas(array $leitura): array
    {
        $alertas = [];
        $cadeia = (array) ($leitura['cadeia'] ?? []);
        $vigentes = (array) ($leitura['onus_vigentes'] ?? []);
        $cancelados = (array) ($leitura['onus_cancelados'] ?? []);
        $donos = (array) ($leitura['proprietarios_atuais'] ?? []);

        foreach (self::transmissoesAposConstricao($leitura) as [$onus, $t]) {
            $alertas[] = [
                'codigo' => 'venda_apos_constricao',
                'nivel' => 'vermelho',
                'texto' => 'Transmissão registrada ('.$t['ato'].') depois de '.mb_strtolower(self::TIPOS_ONUS[$onus['tipo']]).' ('.$onus['ato'].') que ainda valia na data.',
                'atos' => [$onus['ato'], $t['ato']],
            ];
        }

        foreach ($donos as $dono) {
            if (($dono['falecido'] ?? false) === true) {
                $alertas[] = [
                    'codigo' => 'titular_falecido',
                    'nivel' => 'vermelho',
                    'texto' => 'Há registro de óbito de '.($dono['nome'] ?: 'um titular').' sem partilha registrada nesta matrícula.',
                    'atos' => array_values(array_filter([(string) ($dono['ato'] ?? '')])),
                ];
            }
        }

        // Dono atual que virou dono pela consolidação da alienação fiduciária: o imóvel foi tomado
        // pelo credor por falta de pagamento, e a venda por ele segue a Lei 9.514/97 (dois leilões,
        // preferência do devedor). Quem compra precisa ver os leilões, não só a matrícula.
        $fiduciarias = array_filter($cancelados, fn ($o) => ($o['tipo'] ?? '') === 'alienacao_fiduciaria');
        foreach ($donos as $dono) {
            $atoDono = mb_strtoupper(preg_replace('/\s+/', '', (string) ($dono['ato'] ?? '')) ?? '');
            $porAto = $atoDono !== '' && array_filter($fiduciarias, fn ($o) => mb_strtoupper(preg_replace('/\s+/', '', (string) ($o['ato_cancelamento'] ?? '')) ?? '') === $atoDono) !== [];
            // `FORMAS` não tem consolidação (o modelo devolve `outra`): vale também o que o próprio ato escreve.
            if ($porAto || self::veioDeConsolidacao($dono)) {
                $alertas[] = [
                    'codigo' => 'consolidacao_fiduciaria',
                    'nivel' => 'amarelo',
                    'texto' => 'Propriedade consolidada em nome do credor fiduciário'.($dono['ato'] ? ' ('.$dono['ato'].')' : '').': o imóvel foi tomado por falta de pagamento. A venda pelo credor segue os leilões da Lei 9.514/97; peça os editais e atas dos leilões.',
                    'atos' => array_values(array_filter([(string) ($dono['ato'] ?? '')])),
                ];
                break;
            }
        }

        foreach ($donos as $dono) {
            if (self::ehPj($dono)) {
                $alertas[] = [
                    'codigo' => 'titular_pj',
                    'nivel' => 'amarelo',
                    'texto' => 'Imóvel em nome de pessoa jurídica ('.($dono['nome'] ?: 'empresa').'): a venda exige contrato social e ata que autorizem.',
                    'atos' => array_values(array_filter([(string) ($dono['ato'] ?? '')])),
                ];
            }
        }

        foreach ($vigentes as $onus) {
            if (($onus['tipo'] ?? '') === 'alienacao_fiduciaria') {
                $alertas[] = [
                    'codigo' => 'alienacao_fiduciaria',
                    'nivel' => 'amarelo',
                    'texto' => 'Alienação fiduciária em vigor ('.$onus['ato'].'): o imóvel garante uma dívida e a propriedade plena depende da quitação.',
                    'atos' => [$onus['ato']],
                ];
            }
        }

        $datas = [];
        foreach ($cadeia as $t) {
            if (($d = self::data($t['data'] ?? null)) !== null) {
                $datas[] = [$d, (string) $t['ato']];
            }
        }
        usort($datas, fn ($a, $b) => $a[0] <=> $b[0]);
        for ($i = 1; $i < count($datas); $i++) {
            if ($datas[$i - 1][0]->diffInDays($datas[$i][0]) <= 365) {
                $alertas[] = [
                    'codigo' => 'transmissoes_proximas',
                    'nivel' => 'amarelo',
                    'texto' => 'Mais de uma transmissão em 12 meses ('.$datas[$i - 1][1].' e '.$datas[$i][1].').',
                    'atos' => [$datas[$i - 1][1], $datas[$i][1]],
                ];
                break;
            }
        }

        if ($vigentes !== []) {
            $alertas[] = [
                'codigo' => 'onus_sem_cancelamento',
                'nivel' => 'amarelo',
                'texto' => count($vigentes) === 1
                    ? 'Há 1 ônus sem cancelamento registrado.'
                    : 'Há '.count($vigentes).' ônus sem cancelamento registrado.',
                'atos' => array_values(array_map(fn ($o) => (string) $o['ato'], $vigentes)),
            ];
        }

        return $alertas;
    }

    /**
     * CPF/CNPJ completos e válidos que a leitura encontrou (dono atual + anteriores), para o
     * "Consultar os donos". Máscara e DV inválido ficam de fora — nunca se completa documento.
     *
     * @param  array<string,mixed>  $leitura
     * @return list<array{documento: string, nome: string}>
     */
    public static function documentos(array $leitura): array
    {
        $pessoas = (array) ($leitura['proprietarios_atuais'] ?? []);
        foreach ((array) ($leitura['cadeia'] ?? []) as $t) {
            $pessoas = array_merge($pessoas, (array) ($t['transmitentes'] ?? []), (array) ($t['adquirentes'] ?? []));
        }

        $saida = [];
        foreach ($pessoas as $p) {
            $doc = preg_replace('/\D/', '', (string) ($p['documento'] ?? '')) ?? '';
            if ($doc !== '' && self::documentoValido($doc) && ! isset($saida[$doc])) {
                $saida[$doc] = ['documento' => $doc, 'nome' => (string) ($p['nome'] ?? '')];
            }
        }

        return array_values($saida);
    }

    /** Data de documento: `dd/mm/aaaa` (pedido ao modelo) ou ISO. Qualquer outra grafia = desconhecida. */
    public static function data(mixed $valor): ?CarbonImmutable
    {
        $texto = trim((string) $valor);

        try {
            if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $texto, $m)) {
                return CarbonImmutable::createSafe((int) $m[3], (int) $m[2], (int) $m[1], 0, 0, 0) ?: null;
            }
            if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $texto, $m)) {
                return CarbonImmutable::createSafe((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0) ?: null;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    public static function documentoValido(string $digitos): bool
    {
        return match (strlen($digitos)) {
            11 => Cpf::valido($digitos),
            14 => Cnpj::valido($digitos),
            default => false,
        };
    }

    /** @param array<string,mixed> $pessoa */
    private static function ehPj(array $pessoa): bool
    {
        $doc = preg_replace('/\D/', '', (string) ($pessoa['documento'] ?? '')) ?? '';
        if (strlen($doc) === 14) {
            return true;
        }

        return (bool) preg_match('/\b(LTDA|S\.?\s?A\.?|S\/A|EIRELI|EMPREENDIMENTOS|INCORPORADORA|CONSTRUTORA|BANCO|COMPANHIA|CIA|SECURITIZADORA|COOPERATIVA|FUNDO|ASSOCIA[CÇ][AÃ]O|PREFEITURA|MUNIC[IÍ]PIO)\b/u', mb_strtoupper((string) ($pessoa['nome'] ?? '')));
    }

    /**
     * @param  array<string,mixed>|null  $leitura
     * @param  array<string,mixed>  $medicao
     * @return array{status: string, leitura: ?array<string,mixed>, recusados: int, motivo: ?string, medicao: array<string,mixed>}
     */
    private function saida(string $status, ?array $leitura, int $recusados, ?string $motivo, array $medicao): array
    {
        return compact('status', 'leitura', 'recusados', 'motivo', 'medicao');
    }

    /** Páginas de um PDF arquivado no disco `local` (a tela de espera usa para estimar o tempo). */
    public function paginasDoArquivo(string $arquivoPath): ?int
    {
        $disco = Storage::disk('local');
        if ($arquivoPath === '' || str_contains($arquivoPath, '..') || ! $disco->exists($arquivoPath)) {
            return null;
        }

        return $this->paginas($disco->path($arquivoPath), '');
    }

    /**
     * Quanto a leitura costuma levar, em segundos, pelo número de páginas. Medido no gabarito de
     * 2026-10-08 com gpt-6-luna: 45 s (2 páginas) a 58 s (7 páginas). Parametrizado em config.
     */
    public static function segundosEstimados(?int $paginas): int
    {
        $cfg = (array) config('cartorio.leitura_matricula.tempo_estimado', []);

        return (int) round((float) ($cfg['base_s'] ?? 40) + (float) ($cfg['por_pagina_s'] ?? 3) * max(1, (int) ($paginas ?? 3)));
    }

    /** Páginas do PDF: `pdfinfo` quando a imagem tem poppler; senão a contagem de `/Type /Page`. */
    private function paginas(string $caminho, string $conteudo): ?int
    {
        try {
            $processo = new Process(['pdfinfo', $caminho]);
            $processo->setTimeout(15);
            $processo->run();
            if ($processo->isSuccessful() && preg_match('/^Pages:\s+(\d+)/m', $processo->getOutput(), $m)) {
                return (int) $m[1];
            }
        } catch (\Throwable) {
            // sem poppler: cai na contagem abaixo
        }

        $n = preg_match_all('#/Type\s*/Page(?!s)#', $conteudo);

        return $n > 0 ? $n : null;
    }

    /**
     * @return array{conteudo: array<string,mixed>, medicao: array<string,mixed>}|null
     */
    private function chamar(string $pdfBase64): ?array
    {
        if ($this->provedor() === 'openai') {
            return $this->chamarOpenAi($pdfBase64);
        }

        $modelo = $this->modelo();
        $base = rtrim((string) config('services.gemini.base_url'), '/');

        try {
            $resposta = Http::timeout((int) config('services.gemini.timeout', 180))
                ->retry((int) config('services.gemini.tentativas', 3), 4000, throw: false)
                ->withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->post("{$base}/models/{$modelo}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $this->instrucao()]]],
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [
                            ['inlineData' => ['mimeType' => 'application/pdf', 'data' => $pdfBase64]],
                            ['text' => 'Transcreva a matrícula anexa no formato pedido.'],
                        ],
                    ]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $this->esquema(),
                        'thinkingConfig' => ['thinkingLevel' => (string) config('cartorio.leitura_matricula.thinking', 'low')],
                        'temperature' => 0.1,
                    ],
                ]);

            if ($resposta->failed()) {
                Log::warning('Gemini recusou a leitura da matrícula', [
                    'status' => $resposta->status(),
                    'corpo' => mb_substr($resposta->body(), 0, 400),
                ]);

                return null;
            }

            $json = (array) $resposta->json();
            $texto = (string) data_get($json, 'candidates.0.content.parts.0.text', '');
            $conteudo = json_decode($texto, true);

            $entrada = (int) data_get($json, 'usageMetadata.promptTokenCount', 0);
            // O raciocínio é cobrado como saída.
            $saida = (int) data_get($json, 'usageMetadata.candidatesTokenCount', 0) + (int) data_get($json, 'usageMetadata.thoughtsTokenCount', 0);
            $medicao = [
                'tokens_entrada' => $entrada,
                'tokens_saida' => $saida,
                'custo_reais' => $this->custo($entrada, $saida),
            ];

            if (! is_array($conteudo)) {
                Log::warning('Gemini devolveu leitura da matrícula fora do esquema', ['trecho' => mb_substr($texto, 0, 300)]);

                return ['conteudo' => [], 'medicao' => $medicao];
            }

            return ['conteudo' => $conteudo, 'medicao' => $medicao];
        } catch (\Throwable $e) {
            Log::warning('Gemini indisponível para a leitura da matrícula', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * N leituras INDEPENDENTES do mesmo PDF, em paralelo (`cartorio.leitura_matricula.leituras`).
     *
     * Medido no gabarito de 2026-10-08: o gpt-6-luna nunca inventou, mas em cada rodada da matrícula
     * longa (98.244, 7 páginas) ESQUECIA uma coisa diferente — um CPF numa, o valor da R.08 noutra.
     * Omissão aleatória se resolve com duas leituras somadas, não com um modelo maior (gpt-5.5 e
     * gpt-6.1-sol erraram do mesmo jeito a 10× o preço). Em paralelo, o tempo é o da mais lenta.
     *
     * @return list<array{conteudo: array<string,mixed>, medicao: array<string,mixed>}>
     */
    private function chamarVarias(string $pdfBase64): array
    {
        $n = max(1, (int) config('cartorio.leitura_matricula.leituras', 2));
        if ($n === 1 || $this->provedor() !== 'openai') {
            return array_values(array_filter([$this->chamar($pdfBase64)]));
        }

        $base = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');
        $corpo = $this->corpoOpenAi($pdfBase64);
        try {
            $respostas = Http::pool(fn ($pool) => array_map(
                fn ($i) => $pool->as('l'.$i)->timeout((int) config('services.openai.timeout', 240))
                    ->withToken((string) config('services.openai.key'))->post("{$base}/responses", $corpo),
                range(1, $n),
            ));
        } catch (\Throwable $e) {
            Log::warning('OpenAI: leituras em paralelo falharam', ['erro' => $e->getMessage()]);
            $respostas = [];
        }

        $saida = [];
        foreach ($respostas as $resposta) {
            $lida = $resposta instanceof \Illuminate\Http\Client\Response ? $this->interpretarOpenAi($resposta) : null;
            if ($lida !== null) {
                $saida[] = $lida;
            }
        }

        // Nenhuma das paralelas voltou (429 de rajada, rede): uma tentativa sozinha, com retry.
        if ($saida === []) {
            $uma = $this->chamarOpenAi($pdfBase64);
            if ($uma !== null) {
                $saida[] = $uma;
            }
        }

        return $saida;
    }

    /**
     * Funde leituras já travadas. Nunca cria dado: só preenche o campo vazio de uma com o que
     * OUTRA leitura extraiu e conferiu no trecho do mesmo ato, e soma itens que só uma achou.
     * Ônus que uma leitura dá como cancelado e outra como vigente fica VIGENTE com "conferir" —
     * a mesma regra da instrução ao modelo (na dúvida, vigente).
     *
     * @param  list<array<string,mixed>>  $leituras
     * @return array<string,mixed>
     */
    public static function mesclar(array $leituras): array
    {
        $base = array_shift($leituras);
        foreach ($leituras as $outra) {
            $base = self::mesclarDuas($base, $outra);
        }

        return $base;
    }

    /** @return array<string,mixed> */
    private static function mesclarDuas(array $a, array $b): array
    {
        $preencher = function (array $x, array $y): array {
            foreach ($y as $k => $v) {
                if (! array_key_exists($k, $x) || $x[$k] === null || $x[$k] === '' || $x[$k] === []) {
                    $x[$k] = $v;
                }
            }

            return $x;
        };
        $nome = fn ($p) => preg_replace('/[^A-Z0-9]+/', ' ', mb_strtoupper(\Illuminate\Support\Str::ascii((string) ($p['nome'] ?? '')))) ?? '';
        $chavePessoa = fn ($p) => ($p['documento'] ?? null) ?: trim($nome($p));
        $pessoas = function (array $x, array $y) use ($preencher, $nome): array {
            foreach ($y as $py) {
                $achou = false;
                foreach ($x as $i => $px) {
                    $mesmoDoc = ($px['documento'] ?? null) && ($px['documento'] ?? null) === ($py['documento'] ?? null);
                    if ($mesmoDoc || (trim($nome($px)) !== '' && trim($nome($px)) === trim($nome($py)))) {
                        $x[$i] = $preencher($px, $py);
                        $achou = true;
                        break;
                    }
                }
                if (! $achou) {
                    $x[] = $py;
                }
            }

            return $x;
        };

        $a['imovel'] = $preencher((array) ($a['imovel'] ?? []), (array) ($b['imovel'] ?? []));

        // Dono atual: mesma pessoa por documento ou nome; quem só uma leitura achou entra.
        $donos = (array) ($a['proprietarios_atuais'] ?? []);
        foreach ((array) ($b['proprietarios_atuais'] ?? []) as $pb) {
            $i = array_search($chavePessoa($pb), array_map($chavePessoa, $donos), true);
            if ($i === false) {
                $i = array_search(trim($nome($pb)), array_map(fn ($p) => trim($nome($p)), $donos), true);
            }
            if ($i === false) {
                $donos[] = $pb;

                continue;
            }
            $junto = $preencher($donos[$i], $pb);
            // Cônjuge com CPFs diferentes nas duas leituras: nenhuma das duas é confiável.
            $docA = $donos[$i]['conjuge']['documento'] ?? null;
            $docB = $pb['conjuge']['documento'] ?? null;
            if ($docA !== null && $docB !== null && $docA !== $docB) {
                $junto['conjuge'] = null;
            }
            $donos[$i] = $junto;
        }
        $a['proprietarios_atuais'] = $donos;

        // Cadeia por ato.
        $cadeia = [];
        foreach ((array) ($a['cadeia'] ?? []) as $t) {
            $cadeia[self::chaveAto((string) $t['ato']) ?: $t['ato']] = $t;
        }
        foreach ((array) ($b['cadeia'] ?? []) as $t) {
            $k = self::chaveAto((string) $t['ato']) ?: $t['ato'];
            if (! isset($cadeia[$k])) {
                $cadeia[$k] = $t;

                continue;
            }
            $junto = $preencher($cadeia[$k], $t);
            foreach (['transmitentes', 'adquirentes'] as $lado) {
                $junto[$lado] = $pessoas((array) ($cadeia[$k][$lado] ?? []), (array) ($t[$lado] ?? []));
            }
            $cadeia[$k] = $junto;
        }
        $cadeia = array_values($cadeia);
        usort($cadeia, fn ($x, $y) => (self::data($x['data'] ?? null)?->timestamp ?? PHP_INT_MAX) <=> (self::data($y['data'] ?? null)?->timestamp ?? PHP_INT_MAX));
        $a['cadeia'] = $cadeia;

        // Ônus por ato + tipo, lembrando de que lista cada leitura o pôs.
        $onus = [];
        foreach (['a' => $a, 'b' => $b] as $quem => $l) {
            foreach (['onus_vigentes' => 'v', 'onus_cancelados' => 'c'] as $lista => $estado) {
                foreach ((array) ($l[$lista] ?? []) as $o) {
                    $k = (self::chaveAto((string) $o['ato']) ?: $o['ato']).'|'.($o['tipo'] ?? '');
                    if (! isset($onus[$k])) {
                        $onus[$k] = ['item' => $o, 'estados' => [$quem => $estado]];
                    } else {
                        $onus[$k]['item'] = $preencher($onus[$k]['item'], $o);
                        $onus[$k]['estados'][$quem] = $estado;
                    }
                }
            }
        }
        $a['onus_vigentes'] = [];
        $a['onus_cancelados'] = [];
        foreach ($onus as $e) {
            $estados = array_unique(array_values($e['estados']));
            if (count($estados) > 1) {
                $e['item']['observacao'] = trim(($e['item']['observacao'] ?? '').' Conferir: as leituras divergiram sobre o cancelamento.');
                $a['onus_vigentes'][] = $e['item'];
            } else {
                $a[$estados[0] === 'v' ? 'onus_vigentes' : 'onus_cancelados'][] = $e['item'];
            }
        }

        return $a;
    }

    /**
     * O cartório qualifica a parte uma vez e depois escreve só "já qualificado" ou "anteriormente qualificada". O ato
     * manda buscar o documento na própria matrícula, então ele vem do ato que o traz: mesmo nome, um documento só.
     * Nome com dois documentos, documento ilegível ou ato sem essa frase continua vazio.
     *
     * @param  array<string,mixed>  $leitura
     * @return array<string,mixed>
     */
    public static function completarQualificados(array $leitura): array
    {
        $chave = fn (mixed $nome): string => trim(preg_replace('/[^A-Z0-9]+/', ' ', mb_strtoupper(\Illuminate\Support\Str::ascii((string) $nome))) ?? '');
        $documentos = [];
        $anotar = function (mixed $nome, mixed $documento) use (&$documentos, $chave): void {
            $doc = preg_replace('/\D/', '', (string) $documento) ?? '';
            if ($chave($nome) !== '' && $doc !== '') {
                $documentos[$chave($nome)][$doc] = true;
            }
        };
        $completar = function (array $pessoa, mixed $trecho, string $nome = 'nome', string $documento = 'documento') use (&$documentos, $chave): array {
            $achados = array_keys($documentos[$chave($pessoa[$nome] ?? null)] ?? []);
            if (($pessoa[$documento] ?? null) === null && ! ($pessoa['documento_ilegivel'] ?? false) && count($achados) === 1
                && preg_match('/qualificad[oa]s?/iu', (string) $trecho) === 1) {
                $pessoa[$documento] = (string) $achados[0];
            }

            return $pessoa;
        };
        $listasOnus = ['onus_vigentes', 'onus_cancelados'];

        foreach ((array) ($leitura['proprietarios_atuais'] ?? []) as $p) {
            $anotar($p['nome'] ?? null, $p['documento'] ?? null);
        }
        foreach ((array) ($leitura['cadeia'] ?? []) as $t) {
            foreach ([...(array) ($t['transmitentes'] ?? []), ...(array) ($t['adquirentes'] ?? [])] as $p) {
                $anotar($p['nome'] ?? null, $p['documento'] ?? null);
            }
        }
        foreach ($listasOnus as $lista) {
            foreach ((array) ($leitura[$lista] ?? []) as $o) {
                $anotar($o['credor'] ?? null, $o['credor_documento'] ?? null);
            }
        }

        $leitura['proprietarios_atuais'] = array_map(fn ($p) => $completar($p, $p['trecho'] ?? null), (array) ($leitura['proprietarios_atuais'] ?? []));
        $leitura['cadeia'] = array_map(function ($t) use ($completar) {
            foreach (['transmitentes', 'adquirentes'] as $lado) {
                $t[$lado] = array_map(fn ($p) => $completar($p, $t['trecho'] ?? null), (array) ($t[$lado] ?? []));
            }

            return $t;
        }, (array) ($leitura['cadeia'] ?? []));
        foreach ($listasOnus as $lista) {
            $leitura[$lista] = array_map(fn ($o) => $completar($o, $o['trecho'] ?? null, 'credor', 'credor_documento'), (array) ($leitura[$lista] ?? []));
        }

        // Quem vende só vende o que comprou: vendedor sem documento herda o que a matrícula deu a ele no ato em que
        // comprou, antes deste (a cadeia já vem em ordem). Mesmo nome e um documento só; sem compra anterior, fica vazio.
        // Matrícula 28.651: o modelo abreviou com "[...]" justo o "anteriormente qualificada" da devedora no R.-7.
        $compras = [];
        foreach ($leitura['cadeia'] as $i => $t) {
            foreach ((array) ($t['transmitentes'] ?? []) as $j => $p) {
                $achados = array_keys($compras[$chave($p['nome'] ?? null)] ?? []);
                if (($p['documento'] ?? null) === null && ! ($p['documento_ilegivel'] ?? false) && count($achados) === 1) {
                    $leitura['cadeia'][$i]['transmitentes'][$j]['documento'] = (string) $achados[0];
                }
            }
            foreach ((array) ($t['adquirentes'] ?? []) as $p) {
                $doc = preg_replace('/\D/', '', (string) ($p['documento'] ?? '')) ?? '';
                if ($chave($p['nome'] ?? null) !== '' && $doc !== '') {
                    $compras[$chave($p['nome'] ?? null)][$doc] = true;
                }
            }
        }

        return $leitura;
    }

    /**
     * A consolidação da propriedade em favor do credor fiduciário extingue a fiduciária dele: o banco não é mais credor
     * de garantia, é dono (Lei 9.514/97, art. 26). O cartório não averba esse cancelamento à parte, e o modelo, que só
     * cancela com ato expresso, deixava a fiduciária em vigor ao lado do alerta de retomada (matrícula 28.651, R.-6).
     * Só a do MESMO credor que virou dono, registrada antes da consolidação; a de outro credor continua em vigor.
     *
     * @param  array<string,mixed>  $leitura
     * @return array<string,mixed>
     */
    public static function extinguirPelaConsolidacao(array $leitura): array
    {
        $chave = fn (mixed $nome): string => trim(preg_replace('/[^A-Z0-9]+/', ' ', mb_strtoupper(\Illuminate\Support\Str::ascii((string) $nome))) ?? '');
        $digitos = fn (mixed $doc): string => preg_replace('/\D/', '', (string) $doc) ?? '';

        foreach ((array) ($leitura['proprietarios_atuais'] ?? []) as $dono) {
            if (! self::veioDeConsolidacao($dono)) {
                continue;
            }
            $quando = self::data($dono['data_aquisicao'] ?? null);
            $ficam = [];
            foreach ((array) ($leitura['onus_vigentes'] ?? []) as $o) {
                $porDoc = $digitos($o['credor_documento'] ?? null) !== '' && $digitos($dono['documento'] ?? null) !== '';
                $mesmoCredor = $porDoc ? $digitos($o['credor_documento']) === $digitos($dono['documento'])
                    : $chave($o['credor'] ?? null) !== '' && $chave($o['credor'] ?? null) === $chave($dono['nome'] ?? null);
                $registro = self::data($o['data'] ?? null);
                $antes = self::chaveAto((string) ($o['ato'] ?? '')) !== self::chaveAto((string) ($dono['ato'] ?? ''))
                    && ($registro === null || $quando === null || $registro->lessThanOrEqualTo($quando));
                if (($o['tipo'] ?? '') === 'alienacao_fiduciaria' && $mesmoCredor && $antes) {
                    $leitura['onus_cancelados'][] = array_replace($o, ['ato_cancelamento' => $dono['ato'] ?? null, 'data_cancelamento' => $dono['data_aquisicao'] ?? null,
                        'observacao' => 'Extinta pela consolidação da propriedade em favor do credor'.(filled($dono['ato'] ?? null) ? ' ('.$dono['ato'].')' : '').'.']);
                } else {
                    $ficam[] = $o;
                }
            }
            $leitura['onus_vigentes'] = $ficam;
        }

        return $leitura;
    }

    /** O dono de hoje veio da consolidação da fiduciária: pela forma de aquisição ou pelo que o próprio ato escreve. */
    private static function veioDeConsolidacao(array $dono): bool
    {
        return str_contains(mb_strtolower((string) ($dono['forma_aquisicao'] ?? '')), 'consolida')
            || preg_match('/consolida\S*\s+(?:d?a\s+)?propriedade/iu', (string) ($dono['trecho'] ?? '')) === 1;
    }

    /**
     * OpenAI Responses API: o PDF vai como `input_file` (o modelo recebe texto E imagem de cada
     * página, o que importa para matrícula escaneada) e a saída é JSON Schema ESTRITO — o modelo não
     * consegue devolver campo fora do contrato.
     *
     * @return array{conteudo: array<string,mixed>, medicao: array<string,mixed>}|null
     */
    private function chamarOpenAi(string $pdfBase64): ?array
    {
        $base = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');

        try {
            $resposta = Http::timeout((int) config('services.openai.timeout', 240))
                ->retry((int) config('services.openai.tentativas', 2), 4000, throw: false)
                ->withToken((string) config('services.openai.key'))
                ->post("{$base}/responses", $this->corpoOpenAi($pdfBase64));

            return $this->interpretarOpenAi($resposta);
        } catch (\Throwable $e) {
            Log::warning('OpenAI indisponível para a leitura da matrícula', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array<string,mixed> */
    private function corpoOpenAi(string $pdfBase64): array
    {
        return array_filter([
            'model' => $this->modelo(),
            'instructions' => $this->instrucao(),
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_file', 'filename' => 'matricula.pdf', 'file_data' => 'data:application/pdf;base64,'.$pdfBase64],
                    ['type' => 'input_text', 'text' => 'Transcreva a matrícula anexa no formato pedido.'],
                ],
            ]],
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'leitura_matricula', 'strict' => true, 'schema' => self::esquemaJson($this->esquema())]],
            'reasoning' => ($esforco = (string) config('cartorio.leitura_matricula.esforco', 'medium')) !== '' ? ['effort' => $esforco] : null,
        ]);
    }

    /** @return array{conteudo: array<string,mixed>, medicao: array<string,mixed>}|null */
    private function interpretarOpenAi(\Illuminate\Http\Client\Response $resposta): ?array
    {
        if ($resposta->failed()) {
            Log::warning('OpenAI recusou a leitura da matrícula', ['status' => $resposta->status(), 'corpo' => mb_substr($resposta->body(), 0, 400)]);

            return null;
        }

        $json = (array) $resposta->json();
        $texto = '';
        foreach ((array) ($json['output'] ?? []) as $item) {
            foreach ((array) ($item['content'] ?? []) as $parte) {
                if (($parte['type'] ?? null) === 'output_text') {
                    $texto .= (string) $parte['text'];
                }
            }
        }
        $entrada = (int) data_get($json, 'usage.input_tokens', 0);
        $saida = (int) data_get($json, 'usage.output_tokens', 0);
        $medicao = ['tokens_entrada' => $entrada, 'tokens_saida' => $saida, 'custo_reais' => $this->custo($entrada, $saida)];
        $conteudo = json_decode($texto, true);

        if (! is_array($conteudo)) {
            Log::warning('OpenAI devolveu leitura da matrícula fora do esquema', ['trecho' => mb_substr($texto, 0, 300), 'status' => $json['status'] ?? null]);

            return ['conteudo' => [], 'medicao' => $medicao];
        }

        return ['conteudo' => $conteudo, 'medicao' => $medicao];
    }

    /**
     * O esquema do Gemini (OpenAPI em maiúsculas) em JSON Schema ESTRITO da OpenAI: todo campo
     * entra em `required`, e o que era opcional passa a aceitar `null`.
     *
     * @param  array<string,mixed>  $no
     * @return array<string,mixed>
     */
    public static function esquemaJson(array $no, bool $obrigatorio = true): array
    {
        $tipo = strtolower((string) ($no['type'] ?? 'string'));
        $saida = match ($tipo) {
            'object' => [
                'type' => 'object',
                'properties' => array_map(
                    fn ($filho, $chave) => self::esquemaJson($filho, in_array($chave, (array) ($no['required'] ?? []), true)),
                    $no['properties'] ?? [],
                    array_keys($no['properties'] ?? []),
                ),
                'required' => array_keys($no['properties'] ?? []),
                'additionalProperties' => false,
            ],
            'array' => ['type' => 'array', 'items' => self::esquemaJson((array) $no['items'])],
            'boolean' => ['type' => 'boolean'],
            default => array_filter(['type' => 'string', 'enum' => $no['enum'] ?? null]),
        };
        if ($tipo === 'object') {
            $saida['properties'] = array_combine(array_keys($no['properties'] ?? []), $saida['properties']);
        }
        if (! $obrigatorio) {
            $saida['type'] = [$saida['type'], 'null'];
            if (isset($saida['enum'])) {
                $saida['enum'][] = null;
            }
        }

        return $saida;
    }

    public function custo(int $entrada, int $saida): float
    {
        $cfg = (array) config('cartorio.leitura_matricula');
        // Preço por família de modelo (o Pro custa ~4× o Flash); sem entrada, o padrão do config.
        $preco = [(float) ($cfg['usd_por_milhao_entrada'] ?? 0), (float) ($cfg['usd_por_milhao_saida'] ?? 0)];
        foreach ((array) ($cfg['precos_usd'] ?? []) as $prefixo => $par) {
            if (str_contains($this->modelo(), (string) $prefixo)) {
                $preco = [(float) $par[0], (float) $par[1]];
                break;
            }
        }
        $usd = ($entrada * $preco[0] + $saida * $preco[1]) / 1_000_000;

        return round($usd * (float) ($cfg['cambio_usd_brl'] ?? 5.4), 4);
    }

    /** @param array<string,mixed> $bruto */
    private function dentroDoEsquema(array $bruto): bool
    {
        if (! array_key_exists('legivel', $bruto) || ! is_bool($bruto['legivel'])) {
            return false;
        }
        if ($bruto['legivel'] === false) {
            return true;
        }
        foreach (['proprietarios_atuais', 'cadeia', 'onus_vigentes', 'onus_cancelados'] as $lista) {
            if (! isset($bruto[$lista]) || ! is_array($bruto[$lista])) {
                return false;
            }
        }

        return isset($bruto['imovel']) && is_array($bruto['imovel']);
    }

    /**
     * Normaliza a saída, descarta item sem ato e aplica a trava de números por item.
     *
     * @param  array<string,mixed>  $bruto
     * @return array{0: array<string,mixed>, 1: int, 2: int}
     */
    private function limpar(array $bruto): array
    {
        $recusados = 0;
        $semAto = 0;
        $this->indexarTrechos($bruto);

        $imovel = $this->so((array) $bruto['imovel'], ['matricula', 'cartorio', 'descricao', 'area', 'area_terreno', 'area_construida', 'tipo', 'endereco', 'alteracoes', 'trecho_construcao']);
        // Tipo fora da lista não vira palpite: some (a conferência com o CIB fica "não comparável").
        $imovel['tipo'] = in_array($imovel['tipo'], self::TIPOS_IMOVEL, true) ? $imovel['tipo'] : null;
        // A descrição do imóvel é a parte mais longa da abertura: trecho próprio, maior.
        $imovel['trecho'] = mb_substr(trim((string) ($bruto['imovel']['trecho'] ?? '')), 0, self::TRECHO_IMOVEL_MAX) ?: null;
        // O número da matrícula aparece em todo ato ("R.03/98.244"), não necessariamente no trecho
        // da descrição: confere contra todos os trechos do documento.
        $itens = array_filter(array_merge(
            [(array) $bruto['imovel']], (array) $bruto['cadeia'], (array) $bruto['onus_vigentes'], (array) $bruto['onus_cancelados'], (array) $bruto['proprietarios_atuais'],
        ), 'is_array');
        $todosTrechos = (string) json_encode([array_column($itens, 'trecho'), array_column($itens, 'ato')], JSON_UNESCAPED_UNICODE);
        $matricula = $imovel['matricula'];
        // O imóvel é descrito na abertura e alterado por averbações (área construída, numeração):
        // os números dele conferem contra o conjunto dos trechos copiados do documento.
        $imovel['trecho'] = trim(($imovel['trecho'] ?? '').' '.implode(' ', $this->trechosPorAto));
        // As áreas (esquema 3) conferem contra os trechos MAIS o da averbação da construção, que costuma
        // ficar fora da abertura. Área que não confere some sem contar como recusa: ela só alimenta a
        // conferência com o CIB, que fica "não comparável", e não pode acender o aviso de toda leitura.
        $trechoConstrucao = mb_substr((string) ($imovel['trecho_construcao'] ?? ''), 0, self::TRECHO_MAX);
        unset($imovel['trecho_construcao']);
        $areas = array_intersect_key($imovel, array_flip(['area_terreno', 'area_construida']));
        $imovel = $this->travar($imovel, $recusados, ['matricula', 'area_terreno', 'area_construida']);
        $semContar = 0;
        $areas = $this->travar($areas + ['trecho' => trim($imovel['trecho'].' '.$trechoConstrucao)], $semContar);
        $imovel['area_terreno'] = $areas['area_terreno'];
        $imovel['area_construida'] = $areas['area_construida'];
        $imovel['trecho'] = mb_substr((string) ($bruto['imovel']['trecho'] ?? ''), 0, self::TRECHO_IMOVEL_MAX) ?: null;
        if (is_string($matricula) && $this->numerosConferem($matricula, ...$this->numerosDoTrecho($todosTrechos))) {
            $imovel['matricula'] = $matricula;
        } elseif (is_string($matricula)) {
            $imovel['matricula'] = null;
            $recusados++;
        }

        $donos = [];
        foreach ((array) $bruto['proprietarios_atuais'] as $p) {
            if (! is_array($p)) {
                continue;
            }
            $p = $this->so($p, ['nome', 'documento', 'fracao', 'forma_aquisicao', 'data_aquisicao', 'ato', 'falecido', 'estado_civil', 'regime_bens', 'conjuge', 'trecho']);
            $p['falecido'] = ($p['falecido'] ?? false) === true;
            $p['conjuge'] = is_array($p['conjuge']) ? $this->conjugeDe($p['conjuge'], $p, $recusados) : null;
            $p = $this->documentoDaPessoa($this->travarNome($this->travar($p, $recusados), 'nome', $recusados), $recusados);
            if (trim((string) ($p['nome'] ?? '')) !== '' || ($p['documento'] ?? null) !== null) {
                $donos[] = $p;
            }
        }

        $cadeia = [];
        foreach ((array) $bruto['cadeia'] as $t) {
            if (! is_array($t) || ! $this->temAto($t)) {
                $semAto++;

                continue;
            }
            $t = $this->so($t, ['ato', 'data', 'forma', 'valor', 'observacao', 'transmitentes', 'adquirentes', 'trecho', 'trecho_valor']);
            $t['forma'] = array_key_exists((string) ($t['forma'] ?? ''), self::FORMAS) ? $t['forma'] : 'outra';
            $trecho = (string) ($t['trecho'] ?? '');
            foreach (['transmitentes', 'adquirentes'] as $lado) {
                $pessoas = [];
                foreach ((array) ($t[$lado] ?? []) as $p) {
                    if (is_array($p)) {
                        $p = $this->so($p, ['nome', 'documento', 'trecho']);
                        $p['trecho'] = trim($trecho.' '.($p['trecho'] ?? ''));
                        $p['ato'] = $t['ato'];
                        $p = $this->documentoDaPessoa($this->travarNome($this->travar($p, $recusados), 'nome', $recusados), $recusados);
                        unset($p['trecho'], $p['ato']);
                        $pessoas[] = $p;
                    }
                }
                $t[$lado] = $pessoas;
            }
            // Sem transmitente e sem forma de transmissão não é venda: é cédula, hipoteca ou outro
            // registro que o modelo pôs na cadeia (R.01 da matrícula 98.244, leitura #1, 2026-10-08).
            // Fora da cadeia, conta como descartado; se for ônus, ele já veio na lista de ônus.
            if ($t['forma'] === 'outra' && $t['transmitentes'] === []) {
                $semAto++;

                continue;
            }
            $cadeia[] = $this->travar($t, $recusados);
        }
        usort($cadeia, fn ($a, $b) => (self::data($a['data'] ?? null)?->timestamp ?? PHP_INT_MAX) <=> (self::data($b['data'] ?? null)?->timestamp ?? PHP_INT_MAX));

        $onus = [];
        foreach (['onus_vigentes', 'onus_cancelados'] as $lista) {
            $onus[$lista] = [];
            foreach ((array) $bruto[$lista] as $o) {
                if (! is_array($o) || ! $this->temAto($o)) {
                    $semAto++;

                    continue;
                }
                $o = $this->so($o, ['ato', 'tipo', 'data', 'credor', 'credor_documento', 'processo', 'valor', 'observacao', 'ato_cancelamento', 'data_cancelamento', 'trecho', 'trecho_valor']);
                $o['tipo'] = array_key_exists((string) ($o['tipo'] ?? ''), self::TIPOS_ONUS) ? $o['tipo'] : 'outro';
                $o = $this->travarNome($this->travar($o, $recusados), 'credor', $recusados);
                if (($o['credor_documento'] ?? null) !== null) {
                    $doc = preg_replace('/\D/', '', (string) $o['credor_documento']) ?? '';
                    if (! self::documentoValido($doc)) {
                        $o['credor_documento'] = null;
                        $recusados++;
                    }
                }
                $onus[$lista][] = $o;
            }
        }

        return [[
            'imovel' => $imovel,
            'proprietarios_atuais' => $donos,
            'cadeia' => $cadeia,
            'onus_vigentes' => $onus['onus_vigentes'],
            'onus_cancelados' => $onus['onus_cancelados'],
        ], $recusados, $semAto];
    }

    /**
     * Cônjuge escrito na qualificação do dono: as mesmas travas de qualquer pessoa (nome no trecho,
     * número no trecho, CPF com DV), contra o trecho dele somado ao do dono e aos do mesmo ato.
     * Nome que não passa derruba o cônjuge inteiro: sem nome, não há a quem atribuir o CPF.
     *
     * @param  array<string,mixed>  $conjuge
     * @param  array<string,mixed>  $dono
     * @return array{nome: string, documento: ?string, documento_ilegivel: bool}|null
     */
    private function conjugeDe(array $conjuge, array $dono, int &$recusados): ?array
    {
        $c = $this->so($conjuge, ['nome', 'documento', 'trecho']);
        $c['trecho'] = trim(($c['trecho'] ?? '').' '.($dono['trecho'] ?? ''));
        $c['ato'] = $dono['ato'] ?? null;
        $c = $this->documentoDaPessoa($this->travarNome($this->travar($c, $recusados), 'nome', $recusados), $recusados);
        if (trim((string) ($c['nome'] ?? '')) === '') {
            return null;
        }

        return ['nome' => (string) $c['nome'], 'documento' => $c['documento'] ?? null, 'documento_ilegivel' => (bool) ($c['documento_ilegivel'] ?? false)];
    }

    /**
     * 🔴 A trava, versão NOMES: dono, transmitente, adquirente e credor precisam estar escritos no
     * `trecho` do próprio item — toda palavra do nome (fora preposição), em qualquer ordem.
     *
     * Nasceu da leitura #1 (matrícula 98.244, 2026-10-08): o modelo pôs como credora da R.09 a
     * cessionária que só aparece em ato posterior, e o trecho copiado dizia outra empresa. A trava
     * de números não pega isso; nome que não está no documento citado é tão inventado quanto CPF.
     *
     * @param  array<string,mixed>  $item
     * @return array<string,mixed>
     */
    private function travarNome(array $item, string $campo, int &$recusados): array
    {
        $nome = $item[$campo] ?? null;
        if (! is_string($nome) || trim($nome) === '') {
            return $item;
        }

        if (! self::nomeNoTrecho($nome, $this->trechoDoAto($item))) {
            $item[$campo] = null;
            $item[$campo.'_nao_conferido'] = true;
            $recusados++;
        }

        return $item;
    }

    public static function nomeNoTrecho(string $nome, string $trecho): bool
    {
        $palavras = function (string $texto): array {
            $limpo = preg_replace('/[^A-Z0-9]+/', ' ', mb_strtoupper(\Illuminate\Support\Str::ascii($texto))) ?? '';

            return array_values(array_filter(explode(' ', $limpo), fn ($p) => $p !== ''));
        };
        $doTrecho = array_flip($palavras($trecho));
        $significativas = array_filter($palavras($nome), fn ($p) => ! in_array($p, ['DA', 'DE', 'DO', 'DAS', 'DOS', 'E', 'S', 'A', 'SA'], true));

        if ($significativas === []) {
            return true;
        }
        foreach ($significativas as $p) {
            if (! isset($doTrecho[$p])) {
                return false;
            }
        }

        return true;
    }

    /** @var array<string,string> ato normalizado => todos os trechos que o modelo copiou dele */
    private array $trechosPorAto = [];

    /**
     * Um ato aparece em vários itens (a mesma R.07 é transmissão na cadeia E aquisição do dono
     * atual), e cada item copia um pedaço diferente. Medido em 2026-10-08: o modelo abreviava o
     * trecho do dono com "..." justo no CPF, que estava inteiro no trecho da cadeia — e a trava
     * derrubava um CPF correto. Conferir contra TODOS os trechos do mesmo ato continua sendo
     * conferir contra o documento citado, e não contra o resto da matrícula.
     */
    private function indexarTrechos(array $bruto): void
    {
        $this->trechosPorAto = [];
        $guardar = function (mixed $ato, mixed $trecho): void {
            $chave = self::chaveAto((string) $ato);
            if ($chave !== '' && is_string($trecho) && trim($trecho) !== '') {
                $this->trechosPorAto[$chave] = ($this->trechosPorAto[$chave] ?? '').' '.mb_substr($trecho, 0, self::TRECHO_MAX * 2);
            }
        };
        foreach (['proprietarios_atuais', 'cadeia', 'onus_vigentes', 'onus_cancelados'] as $lista) {
            foreach ((array) ($bruto[$lista] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $guardar($item['ato'] ?? '', $item['trecho'] ?? null);
                $guardar($item['ato'] ?? '', $item['trecho_valor'] ?? null);
                foreach (['transmitentes', 'adquirentes'] as $lado) {
                    foreach ((array) ($item[$lado] ?? []) as $p) {
                        if (is_array($p)) {
                            $guardar($item['ato'] ?? '', $p['trecho'] ?? null);
                        }
                    }
                }
            }
        }
    }

    /** "R.07/8.990", "R-7", "R 07", "R/Nº01" → "R7"/"R1"; "Av.13" → "AV13". */
    public static function chaveAto(string $ato): string
    {
        // Só o sufixo "/número da matrícula" sai ("R.07/8.990"); "R/Nº01" mantém a barra.
        $ato = mb_strtoupper(preg_replace('#\s*/\s*[\d.]+\s*$#', '', $ato) ?? '');
        if (! preg_match('/^\s*(AVERB\w*|AV|REG\w*|R|M)\W*(?:N\W*[º°]?\W*)?0*(\d+)/u', $ato, $m)) {
            return '';
        }
        $tipo = str_starts_with($m[1], 'AV') ? 'AV' : ($m[1] === 'M' ? 'M' : 'R');

        return $tipo.$m[2];
    }

    private function trechoDoAto(array $item): string
    {
        return trim((string) ($item['trecho'] ?? '').' '.($item['trecho_valor'] ?? '').' '.($this->trechosPorAto[self::chaveAto((string) ($item['ato'] ?? ''))] ?? ''));
    }

    /** @param array<string,mixed> $item */
    private function temAto(array $item): bool
    {
        // Grafias reais: "R.3", "Av.5", "R-12", "AV.07", "R/Nº01" (Piraju, 1985), "Reg. 4", "Averbação 2" e
        // "R.-5" (Lages, matrícula 28.651): com um separador só, a cadeia inteira dela caía como item sem ato.
        return preg_match('/^\s*(R|AV|M|REG\w*|AVERB\w*)[\s.\-\/]*(N\s*[º°o.]?\s*)?0*\d+/iu', (string) ($item['ato'] ?? '')) === 1;
    }

    /**
     * Só as chaves do contrato, strings aparadas, trecho no teto.
     *
     * @param  array<string,mixed>  $item
     * @param  list<string>  $chaves
     * @return array<string,mixed>
     */
    private function so(array $item, array $chaves): array
    {
        $saida = [];
        foreach ($chaves as $chave) {
            $valor = $item[$chave] ?? null;
            if (is_string($valor)) {
                $valor = trim($valor);
                $valor = $valor === '' ? null : $valor;
            }
            if (in_array($chave, ['trecho', 'trecho_valor'], true) && is_string($valor)) {
                $valor = mb_substr($valor, 0, self::TRECHO_MAX);
            }
            $saida[$chave] = $valor;
        }

        return $saida;
    }

    /**
     * CPF/CNPJ só passa completo e com DV válido. O resto vira "ilegível no documento".
     *
     * @param  array<string,mixed>  $pessoa
     * @return array<string,mixed>
     */
    private function documentoDaPessoa(array $pessoa, int &$recusados): array
    {
        $bruto = $pessoa['documento'] ?? null;
        $pessoa['documento_ilegivel'] = false;

        if ($bruto === null) {
            return $pessoa;
        }

        $doc = preg_replace('/\D/', '', (string) $bruto) ?? '';
        if (self::documentoValido($doc)) {
            $pessoa['documento'] = $doc;

            return $pessoa;
        }

        $pessoa['documento'] = null;
        $pessoa['documento_ilegivel'] = true;
        $recusados++;

        return $pessoa;
    }

    /**
     * 🔴 A trava, versão documento: todo número de 4+ dígitos num campo precisa estar no `trecho`
     * do próprio item. Campo reprovado vira `null` e conta em `recusados`.
     *
     * Duas comparações, como no dossiê: dinheiro por VALOR (o trecho pode escrever "R$ 150.000,00"
     * e o campo "150000.00"), o resto por sequência de dígitos normalizada.
     *
     * @param  array<string,mixed>  $item
     * @return array<string,mixed>
     */
    private function travar(array $item, int &$recusados, array $pular = []): array
    {
        $trecho = $this->trechoDoAto($item);
        [$sequencias, $valores] = $this->numerosDoTrecho($trecho);

        foreach ($item as $campo => $valor) {
            if (! is_string($valor) || in_array($campo, self::CAMPOS_SEM_TRAVA, true) || in_array($campo, $pular, true)) {
                continue;
            }
            if (! $this->numerosConferem($valor, $sequencias, $valores)) {
                $item[$campo] = null;
                $recusados++;
            }
        }

        return $item;
    }

    /**
     * @param  array<string,true>  $sequencias
     * @param  array<string,true>  $valores
     */
    private function numerosConferem(string $texto, array $sequencias, array $valores): bool
    {
        $reprovado = false;

        $restante = preg_replace_callback(
            '/\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+,\d{1,2}/',
            function (array $m) use ($valores, $sequencias, &$reprovado) {
                $numero = (float) str_replace(',', '.', str_replace('.', '', $m[0]));
                $digitos = ltrim(preg_replace('/\D/', '', $m[0]) ?? '', '0');
                // Valor por VALOR; um número pontuado que não é dinheiro (matrícula "12.345") ainda
                // passa se a sequência de dígitos estiver no trecho.
                if (! isset($valores[number_format($numero, 2, '.', '')]) && ! isset($sequencias[$digitos])) {
                    $reprovado = true;
                }

                return ' ';
            },
            $texto,
        ) ?? $texto;

        if ($reprovado) {
            return false;
        }

        // Documento e processo vêm com ponto, traço e barra: a sequência inteira tem de bater.
        preg_match_all('/\d[\d.\-\/]*\d|\d+/', $restante, $achados);
        foreach ($achados[0] as $bruto) {
            $digitos = ltrim(preg_replace('/\D/', '', $bruto) ?? '', '0');
            if (strlen($digitos) >= self::DIGITOS_MINIMOS && ! isset($sequencias[$digitos])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{0: array<string,true>, 1: array<string,true>}
     */
    private function numerosDoTrecho(string $trecho): array
    {
        $sequencias = [];
        preg_match_all('/\d[\d.\-\/, ]*\d|\d+/', $trecho, $achados);
        foreach ($achados[0] as $bruto) {
            foreach ([preg_replace('/\D/', '', $bruto), ...(preg_split('/\D+/', $bruto) ?: [])] as $pedaco) {
                $pedaco = ltrim((string) $pedaco, '0');
                if (strlen($pedaco) >= self::DIGITOS_MINIMOS) {
                    $sequencias[$pedaco] = true;
                }
            }
            // "123.456.789-09" com espaço no meio ("123.456.789 - 09") também é o mesmo documento.
            foreach (preg_split('/[ ,]+/', $bruto) ?: [] as $parte) {
                $parte = ltrim(preg_replace('/\D/', '', $parte) ?? '', '0');
                if (strlen($parte) >= self::DIGITOS_MINIMOS) {
                    $sequencias[$parte] = true;
                }
            }
        }

        $valores = [];
        preg_match_all('/\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+,\d{1,2}|\d+(?:\.\d+)?/', $trecho, $achados);
        foreach ($achados[0] as $bruto) {
            $numero = str_contains($bruto, ',')
                ? (float) str_replace(',', '.', str_replace('.', '', $bruto))
                : (float) str_replace('.', '', $bruto);
            $valores[number_format($numero, 2, '.', '')] = true;
        }

        return [$sequencias, $valores];
    }

    private function instrucao(): string
    {
        return <<<'TXT'
        Você transcreve uma matrícula de imóvel do Registro de Imóveis brasileiro, enviada como PDF
        escaneado. O resultado vai para um advogado ou comprador conferir ato por ato.

        Se o texto exigir venda em leilão, copie essa passagem na restrição do tipo "outro".
        Se a restrição foi cancelada, registre-a apenas em onus_cancelados.
        Em documento, copie a emissão da certidão (emitido_em em DD/MM/AAAA), validade_dias somente
        se expressa em dias e trecho literal com a indicação da emissão e do prazo, mantendo as
        quebras de linha. Não use datas de atos. Deixe nulo o que não estiver escrito.

        REGRAS QUE NÃO SE QUEBRAM:

        1. Transcreva. Não infira, não complete, não deduza. O que não estiver escrito no documento
           fica vazio.
        2. A cadeia de donos é SÓ transmissão de propriedade (alguém deixa de ser dono e outro passa a
           ser). Hipoteca, cédula de crédito, penhora, alienação fiduciária e averbações vão em ônus
           ou ficam de fora da cadeia.
        2b. Todo item de cadeia de donos e de ônus tem o ATO de onde saiu, como o documento escreve
           ("R.3", "Av.5", "R-12", "AV.07"). Item sem ato identificável NÃO entra.
        3. Todo item tem "trecho": até 200 caracteres COPIADOS LITERALMENTE do ato, contendo os
           números que você pôs nos campos (CPF/CNPJ, valor, processo). Número que não estiver no
           trecho será descartado por uma conferência automática.
        4. CPF e CNPJ exatamente como impressos. Se estiver cortado, borrado ou mascarado, deixe o
           campo vazio. Nunca adivinhe dígito.
        5. Datas no formato DD/MM/AAAA quando o ato traz a data completa; senão, vazio.
        4a. Quando o valor está longe do início do ato (outra linha ou outra página), copie em
           "trecho_valor" a passagem literal que contém o valor (até 200 caracteres).
        4b. Ato pode continuar na PÁGINA SEGUINTE ("continua no verso", "ficha 02"): o valor, o
           título e as partes de um registro muitas vezes estão depois da quebra. Leia o ato até
           o fim antes de preencher. Número partido entre linhas ("504.875.828" e "53" na linha de
           baixo) é UM número só: junte as partes no campo e no trecho.
        5a. Nunca use reticências ("...") no meio do trecho que separem o nome do CPF/CNPJ ou do
           valor: copie a passagem contínua que contém os dois.
        5b. O "trecho" de cada item e de cada pessoa contém o NOME exatamente como no ato. Credor é
           quem consta NAQUELE ato; cessão do crédito a outra empresa em ato posterior vai na
           observação, não no credor. Nome que não estiver no trecho será descartado.
        5c. Bloqueio judicial é "indisponibilidade". Compromisso/promessa de compra e venda
           registrado é ônus "compromisso_compra_venda" (não é transmissão: o dono continua o mesmo).
           Cláusula restritiva dentro de uma doação (destinação, reversão) vai como ônus "outro" com
           o ato da doação. Consolidação da propriedade fiduciária É transmissão (forma "outra",
           transmitentes = devedores fiduciantes, adquirente = credor).
        6. Ônus registrado sem cancelamento expresso em ato posterior está EM VIGOR. Em dúvida entre
           vigente e cancelado, ponha em vigentes com observação "conferir".
        7. Cancelado só com o ato do cancelamento identificado (ato_cancelamento).
        8. Proprietários atuais = quem detém o imóvel depois do último ato de transmissão. Marque
           "falecido" só se houver averbação/registro de óbito do titular sem partilha posterior.
        8a. Cônjuge e regime de bens só quando o ato escreve na qualificação daquele proprietário ("casado com", "sob o regime da"). Não deduza casamento de sobrenome igual nem de outro ato. Se o cônjuge também é proprietário atual, ele aparece nos dois lugares.
        9. Se o documento for ilegível, estiver cortado de forma que não dê para ler os atos, ou
           não for uma matrícula, devolva legivel=false com o motivo.

        CAMPOS:
        - imovel: número da matrícula, cartório, descrição resumida (1 a 3 linhas), área, endereço,
          alterações (mudança de numeração, desmembramento, unificação, construção averbada),
          area_terreno (a área do terreno ou da fração ideal, copiada como está no ato, ex.: "300,00 m²"),
          area_construida (a área construída VIGENTE: a da última averbação de construção, ampliação ou
          demolição; da unidade, quando for apartamento ou sala; null se nenhuma construção foi averbada),
          tipo (um de: terreno, casa, apartamento, sala, loja, galpao, rural, vaga, outro; "terreno" quando
          a matrícula só descreve o lote, sem construção averbada), trecho_construcao (até 300 caracteres
          literais do ato que averbou a área construída vigente, com o número da área; null sem averbação),
          trecho (até 600 caracteres literais da abertura, incluindo a frase da ÁREA e a do
          endereço/rua).
        - proprietarios_atuais: nome, documento, fração (ex.: "50%", "1/2"), forma de aquisição,
          data de aquisição, ato, falecido, trecho, e estado civil, regime de bens e cônjuge (nome,
          documento e o trecho literal com o nome e o CPF dele), só quando escritos na qualificação
          desse proprietário.
        - cadeia: cada transmissão de propriedade em ordem cronológica: ato, data, forma
          (compra_e_venda, heranca_partilha, doacao, arrematacao, adjudicacao, integralizacao,
          outra), transmitentes e adquirentes (nome, documento e o trecho literal com o nome e o
          documento daquela pessoa), valor declarado, observação, trecho.
        - onus_vigentes e onus_cancelados: ato, tipo (penhora, hipoteca, alienacao_fiduciaria,
          usufruto, indisponibilidade, arresto, sequestro, inalienabilidade, impenhorabilidade,
          incomunicabilidade, servidao, acao_averbada, compromisso_compra_venda, outro), data,
          credor ou beneficiário (no compromisso, o promitente comprador),
          documento do credor, número do processo, valor, observação, trecho; nos cancelados
          também ato_cancelamento e data_cancelamento.
        TXT;
    }

    /** @return array<string,mixed> */
    private function esquema(): array
    {
        $texto = ['type' => 'STRING'];
        $pessoa = [
            'type' => 'OBJECT',
            // Trecho próprio da pessoa: o do ato inteiro corta em 200 caracteres e o CPF do segundo
            // adquirente ficava de fora, derrubado pela trava (smoke de 2026-10-08).
            'properties' => ['nome' => $texto, 'documento' => $texto, 'trecho' => $texto],
            'required' => ['nome'],
        ];
        $onus = [
            'type' => 'OBJECT',
            'properties' => [
                'ato' => $texto,
                'tipo' => ['type' => 'STRING', 'enum' => array_keys(self::TIPOS_ONUS)],
                'data' => $texto,
                'credor' => $texto,
                'credor_documento' => $texto,
                'processo' => $texto,
                'valor' => $texto,
                'observacao' => $texto,
                'ato_cancelamento' => $texto,
                'data_cancelamento' => $texto,
                'trecho' => $texto,
                'trecho_valor' => $texto,
            ],
            'required' => ['ato', 'tipo', 'trecho'],
        ];

        return [
            'type' => 'OBJECT',
            'properties' => [
                'legivel' => ['type' => 'BOOLEAN'],
                'motivo_ilegivel' => $texto,
                'documento' => ['type' => 'OBJECT', 'properties' => ['emitido_em' => $texto, 'validade_dias' => $texto, 'trecho' => $texto]],
                'imovel' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'matricula' => $texto,
                        'cartorio' => $texto,
                        'descricao' => $texto,
                        'area' => $texto,
                        'area_terreno' => $texto,
                        'area_construida' => $texto,
                        'tipo' => $texto,
                        'trecho_construcao' => $texto,
                        'endereco' => $texto,
                        'alteracoes' => $texto,
                        'trecho' => $texto,
                    ],
                    'required' => ['matricula', 'descricao', 'trecho'],
                ],
                'proprietarios_atuais' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'nome' => $texto,
                            'documento' => $texto,
                            'fracao' => $texto,
                            'forma_aquisicao' => $texto,
                            'data_aquisicao' => $texto,
                            'ato' => $texto,
                            'falecido' => ['type' => 'BOOLEAN'],
                            'estado_civil' => $texto,
                            'regime_bens' => $texto,
                            'conjuge' => $pessoa,
                            'trecho' => $texto,
                        ],
                        'required' => ['nome', 'ato', 'trecho'],
                    ],
                ],
                'cadeia' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'ato' => $texto,
                            'data' => $texto,
                            'forma' => ['type' => 'STRING', 'enum' => array_keys(self::FORMAS)],
                            'transmitentes' => ['type' => 'ARRAY', 'items' => $pessoa],
                            'adquirentes' => ['type' => 'ARRAY', 'items' => $pessoa],
                            'valor' => $texto,
                            'observacao' => $texto,
                            'trecho' => $texto,
                            'trecho_valor' => $texto,
                        ],
                        'required' => ['ato', 'forma', 'adquirentes', 'trecho'],
                    ],
                ],
                'onus_vigentes' => ['type' => 'ARRAY', 'items' => $onus],
                'onus_cancelados' => ['type' => 'ARRAY', 'items' => $onus],
            ],
            // Listas obrigatórias: sem isso o Flash devolvia só o imóvel e o dono e parava
            // (smoke de 2026-10-08, resultado 1696). Lista vazia é resposta; lista ausente não.
            'required' => ['legivel', 'imovel', 'proprietarios_atuais', 'cadeia', 'onus_vigentes', 'onus_cancelados'],
        ];
    }
}
