<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Contracts\FonteDocumentoEntrega;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Support\Documento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ComprovanteArquivador
{
    /**
     * Teto do COMPROVANTE — o recibo de uma consulta feita. 10 MB sobra para qualquer certidão,
     * espelho de tela ou XML.
     */
    private const TAMANHO_MAXIMO_BYTES = 10 * 1024 * 1024;

    /**
     * Teto do DOCUMENTO — o arquivo que o cliente comprou, não o recibo de que a compra ocorreu.
     *
     * 🔴 Existe porque o teto de comprovante fez a plataforma RECUSAR uma entrega paga. Em
     * 2026-08-22 (lote 355, usuário 1) a visualização de matrícula do RI voltou com 47.585.908
     * bytes — matrícula antiga, digitalizada página a página em imagem, sem camada de texto. O
     * `arquivar()` viu 47 MB, log
     * `Não foi possível arquivar comprovante de consulta {"motivo":"arquivo excede o limite de 10 MB"}`,
     * devolveu `null`, e `CertidaoPedidoService::concluir()` gravou `comprovante_arquivo => null`.
     * Resultado no card: o link caía na URL da InfoSimples, que EXPIRA em 7 dias — passada a
     * semana, o cliente tinha pago R$ 44,00 de emolumento por um link morto, e a origem não
     * reemite sem cobrar de novo.
     *
     * 64 MB porque a matrícula escaneada é o maior arquivo que este produto entrega, e uma
     * matrícula com muitos atos é PDF de imagem multiplicado por dezenas de páginas.
     */
    private const TAMANHO_MAXIMO_DOCUMENTO_BYTES = 64 * 1024 * 1024;

    /** Matrículas listadas no PDF da Pesquisa Prévia; acima disso o dompdf estoura 256 MB. */
    public const PESQUISA_PREVIA_LINHAS_PDF = 300;

    /**
     * Preserva o ponteiro do comprovante que está sendo SUBSTITUÍDO, em `comprovantes_anteriores`.
     *
     * 🔴 Um arquivo só existe em Meus Arquivos enquanto ALGUÉM aponta para ele. Vários fluxos
     * trocam `comprovante_arquivo` por um arquivo melhor — a Pesquisa Prévia troca o sintético
     * pelo relatório oficial do ONR, a etapa 2 do cartório troca o recibo do portal pela matrícula,
     * um retry re-arquiva a mesma fonte — e o arquivo antigo continuava no disco SEM ponteiro:
     * pesava na cota do cliente, aparecia na central sem dizer de onde veio e não tinha como voltar
     * à tela de origem. Medido em produção em 2026-08-22: 6 arquivos nessa situação, dois deles do
     * mesmo dia (recibo do RI de 106 KB e sintético da Pesquisa Prévia de 87 KB).
     *
     * Não apaga nada: o arquivo velho pode ser a única prova de uma etapa que aconteceu. Só o
     * mantém rastreável — a central passa a exibi-lo como "versão anterior" da mesma consulta.
     *
     * 🔴 As PÁGINAS DE ORIGEM entram no mesmo histórico. Uma passada que refaz a fonte re-arquiva
     * o jogo inteiro — comprovante e páginas cruas — e o `origem_paginas` do bloco novo substitui
     * o do antigo em bloco. Enquanto só o comprovante era preservado, cada retentativa largava as
     * páginas da passada anterior no disco sem ponteiro nenhum: pesavam na cota e apareciam na
     * central sem dizer de que consulta vieram. Medido em 2026-09-09: 51 arquivos assim, 8 deles
     * de uma única fonte do lote 592.
     *
     * @param  array<string, mixed>  $blocoAntigo  bloco já persistido em `resultado_dados[fonte]`
     * @param  array<string, mixed>  $blocoNovo  bloco que vai substituí-lo
     * @return array<string, mixed> o bloco novo, com o histórico de ponteiros acumulado
     */
    public static function preservarComprovanteAnterior(array $blocoAntigo, array $blocoNovo): array
    {
        $antigo = (string) ($blocoAntigo['comprovante_arquivo'] ?? '');
        $novo = (string) ($blocoNovo['comprovante_arquivo'] ?? '');

        $anteriores = array_merge(
            array_filter((array) ($blocoAntigo['comprovantes_anteriores'] ?? []), 'is_string'),
            array_filter((array) ($blocoNovo['comprovantes_anteriores'] ?? []), 'is_string'),
        );

        if ($antigo !== '' && $antigo !== $novo) {
            $anteriores[] = $antigo;
        }

        // Página de origem que o jogo novo NÃO reaproveitou vira versão anterior pelo mesmo
        // caminho do comprovante — o que o bloco novo endereça segue endereçado por ele.
        $vigentes = self::paginasDeOrigem($blocoNovo);

        foreach (self::paginasDeOrigem($blocoAntigo) as $pagina) {
            if (! in_array($pagina, $vigentes, true)) {
                $anteriores[] = $pagina;
            }
        }

        // O ponteiro atual nunca se repete no histórico: o mesmo arquivo apareceria duas vezes na
        // central, uma delas rotulada "versão anterior" de si mesma.
        $anteriores = array_values(array_unique(array_filter(
            $anteriores,
            fn (string $path) => $path !== '' && $path !== $novo && ! in_array($path, $vigentes, true),
        )));

        if ($anteriores !== []) {
            $blocoNovo['comprovantes_anteriores'] = $anteriores;
        }

        return $blocoNovo;
    }

    /**
     * Ponteiros de arquivo das páginas cruas da origem de um bloco (`origem_paginas[].arquivo`).
     * Página sem `arquivo` é procedência sem evidência salva — não há o que rastrear.
     *
     * @param  array<string, mixed>  $bloco
     * @return list<string>
     */
    private static function paginasDeOrigem(array $bloco): array
    {
        $paths = [];

        foreach ((array) ($bloco['origem_paginas'] ?? []) as $pagina) {
            $path = is_array($pagina) ? (string) ($pagina['arquivo'] ?? '') : '';

            if ($path !== '') {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }

    /** Teto de bytes para a fonte: documento entregue tem o seu, o resto usa o de comprovante. */
    public static function tamanhoMaximoDe(?string $chaveFonte): int
    {
        return self::ehDocumentoEntrega($chaveFonte)
            ? self::TAMANHO_MAXIMO_DOCUMENTO_BYTES
            : self::TAMANHO_MAXIMO_BYTES;
    }

    /**
     * O arquivo desta fonte é a ENTREGA comprada, e não o recibo de uma consulta.
     *
     * 🔴 Quem responde é a PRÓPRIA FONTE, via {@see FonteDocumentoEntrega} — não uma lista de
     * chaves aqui dentro. A lista existiu por algumas horas e era a mesma armadilha com outro nome:
     * fonte de cartório nova nasceria com teto de comprovante, e o bug do lote 355 voltaria calado,
     * porque ninguém lembra de editar um array em outro arquivo ao plugar uma fonte.
     *
     * Consumido também fora do arquivamento: a central de arquivos avisa antes de excluir, porque
     * apagar um recibo é reversível (basta reconsultar) e apagar uma matrícula não é — a origem só
     * reemite cobrando outro emolumento.
     *
     * Fonte desconhecida (chave de lote antigo, fonte removida do catálogo) cai no teto de
     * comprovante: o padrão conservador é o que NÃO gasta disco do cliente por engano.
     */
    public static function ehDocumentoEntrega(?string $chaveFonte): bool
    {
        $chave = trim((string) $chaveFonte);

        if ($chave === '') {
            return false;
        }

        return app(FonteRegistry::class)->get($chave) instanceof FonteDocumentoEntrega;
    }

    /** Rótulos amigáveis por chave de fonte (mesmas chaves de resultado_dados). */
    private const ROTULOS_FONTE = [
        'rfb_representacao_penal' => 'Receita Federal: Representações Fiscais para Fins Penais',
        'certidao_tjgo_civel_1g_pf' => 'TJGO: Cível, 1º grau, PF',
        'certidao_tjgo_criminal_1g_pf' => 'TJGO: Criminal, 1º grau, PF',
        'certidao_tjgo_civel_2g_pf' => 'TJGO: Cível, 2º grau, PF',
        'certidao_tjgo_criminal_2g_pf' => 'TJGO: Criminal, 2º grau, PF',
        'certidao_tjgo_civel_2g_pj' => 'TJGO: Cível, 2º grau, PJ',
        'certidao_tjgo_criminal_2g_pj' => 'TJGO: Criminal, 2º grau, PJ',
        'certidao_tjes' => 'TJES: 1ª instância (cível, criminal, militar, fiscal, recuperação)',
        'certidao_tjes_civel_2g' => 'TJES: Cível, 2ª instância',
        'certidao_tjes_criminal_2g' => 'TJES: Criminal, 2ª instância',
        'certidao_tjto_civel_1g' => 'TJTO: Cível, 1º grau',
        'certidao_tjto_criminal_1g' => 'TJTO: Criminal, 1º grau',
        'certidao_tjto_falencia_1g' => 'TJTO: Falência e Recuperações, 1º grau',
        'certidao_tjto_execucao_fiscal_1g' => 'TJTO: Execuções Fiscais, 1º grau',
        'certidao_tjto_geral_1g' => 'TJTO: Geral, 1º grau',
        'certidao_tjto_tutela_curatela_1g' => 'TJTO: Tutela e Curatela, 1º grau',
        'certidao_tjto_civel_2g' => 'TJTO: Cível, 2º grau',
        'certidao_tjto_criminal_2g' => 'TJTO: Criminal, 2º grau',
        'certidao_tjto_geral_2g' => 'TJTO: Geral, 2º grau',
        'cadastro' => 'Cadastro CNPJ',
        'cnd_federal' => 'CND Federal',
        'cnd_estadual' => 'CND Estadual',
        'cnd_municipal' => 'CND Municipal',
        'cnd_municipal_direta' => 'CND Municipal',
        'cnd_estadual_direta_mg' => 'CND Estadual',
        // "Cnd Obra" seria o Title Case do fallback, e o arquivo que o cliente guarda no dossiê do
        // imóvel precisa dizer o que é.
        'cnd_obra' => 'Certidão de Obra (CNO)',
        'crf_fgts' => 'CRF FGTS',
        'cndt' => 'CNDT',
        'sintegra' => 'SINTEGRA',
        // Origens públicas sem documento próprio: aqui o rótulo aparece no NOME do arquivo e no
        // cabeçalho do comprovante que nós emitimos, então o fallback Title Case da chave
        // ("Siam Processos") virava o nome do órgão na peça que o cliente arquiva.
        'cetesb_licenciamento' => 'CETESB Licenciamento',
        'siam_processos' => 'SIAM-MG Processos Ambientais',
        'geosampa_melhoramento_viario' => 'GeoSampa Melhoramento Viário',
        'geosampa_tombamento' => 'GeoSampa Tombamento e Patrimônio',
        'geosampa_imovel_notificado' => 'GeoSampa Imóvel Notificado (PEUC)',
        'geosampa_tca' => 'GeoSampa Termo de Compromisso Ambiental',
        'geosampa_vegetacao_significativa' => 'GeoSampa Vegetação Significativa',
        'geosampa_areas_contaminadas' => 'GeoSampa Áreas Contaminadas',
        'geosampa_geotecnico' => 'GeoSampa Restrições Geotécnicas',
        'geosampa_desapropriacao' => 'GeoSampa Desapropriação',
        'geosampa_metro_cptm' => 'GeoSampa Metrô e CPTM',
        // Sem documento da origem no achado (o `200` vem sem `site_receipt`): o cabeçalho da peça
        // nossa dizia "Bcb Valores Receber".
        'bcb_valores_receber' => 'Banco Central Valores a Receber',
        // Caminho próprio sem documento da origem (2026-09-30): o cabeçalho dizia
        // "Spu Dados Imoveis" e "Inpi Marcas Titular" no lote 814.
        'spu_dados_imoveis' => 'SPU Imóveis da União',
        'inpi_marcas_titular' => 'INPI Marcas do Titular',
        // Caminho próprio do SICAR (2026-10-20): o cabeçalho dizia "Car Imovel"/"Car Demonstrativo".
        'car_imovel' => 'CAR Imóvel Rural (SICAR)',
        'car_demonstrativo' => 'CAR Demonstrativo (SICAR)',
    ];

    /** Sufixo por tipo de arquivo do snapshot clearance (html/xml/site_receipt). */
    private const ROTULOS_TIPO_ARQUIVO = [
        'html' => 'espelho',
        'xml' => 'XML',
        'site_receipt' => 'recibo',
    ];

    /** Rótulo canônico de comprovante de fonte de consulta CNPJ (ex.: "CND Federal 04252011000110"). */
    public static function rotuloFonte(string $chave, ?string $documento = null): string
    {
        $rotulo = self::ROTULOS_FONTE[$chave]
            ?? Str::of($chave)->replace('_', ' ')->title()->toString();
        $digitos = \App\Support\Cnpj::digitos((string) $documento);

        return trim($rotulo.($digitos !== '' ? " {$digitos}" : ''));
    }

    /** Rótulo canônico de comprovante de documento fiscal (ex.: "NF-e {chave} - espelho"). */
    public static function rotuloDocumento(string $tipoDocumento, string $chaveAcesso, string $tipoArquivo): string
    {
        $doc = strtoupper($tipoDocumento) === 'CTE' ? 'CT-e' : 'NF-e';
        $sufixo = self::ROTULOS_TIPO_ARQUIVO[$tipoArquivo] ?? $tipoArquivo;

        return trim("{$doc} {$chaveAcesso} - {$sufixo}");
    }

    /** Extrai o rótulo do nome do arquivo ("{rotulo}__{ulid}.{ext}"); null em path legado só-ULID. */
    public static function rotuloDePath(string $path): ?string
    {
        $filename = (string) pathinfo($path, PATHINFO_FILENAME);
        if (! str_contains($filename, '__')) {
            return null;
        }

        $rotulo = trim(Str::beforeLast($filename, '__'));

        return $rotulo !== '' ? $rotulo : null;
    }

    /**
     * Renomeia um arquivo legado (só-ULID) para o formato rotulado, preservando o ULID.
     * Retorna o novo path, ou null quando não há o que fazer (já rotulado, rótulo vazio,
     * path fora de comprovantes/ ou arquivo inexistente).
     */
    public function renomearComRotulo(string $path, string $rotulo): ?string
    {
        if (! str_starts_with($path, 'comprovantes/') || str_contains($path, '..')) {
            return null;
        }
        if (self::rotuloDePath($path) !== null) {
            return null;
        }

        $base = $this->sanitizarRotulo($rotulo);
        if ($base === '') {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }

        $novoPath = dirname($path).'/'.$base.'__'.basename($path);
        if ($disk->exists($novoPath) || ! $disk->move($path, $novoPath)) {
            return null;
        }

        return $novoPath;
    }

    /**
     * Baixa o arquivo da origem e o guarda no disco privado do usuário.
     *
     * `$tamanhoMaximoBytes` vem de {@see self::tamanhoMaximoDe()} — quem entrega DOCUMENTO passa o
     * teto maior; sem ele vale o teto de comprovante.
     *
     * 🔴 O corpo vai para arquivo TEMPORÁRIO (`Http::sink`), nunca para uma string. Um PDF de
     * matrícula escaneada tem dezenas de MB, e `$response->body()` + `Storage::put()` mantinham o
     * conteúdo DUAS vezes em memória contra um `memory_limit` de 256 MB. Streaming também é o que
     * permite abortar por tamanho sem ter o arquivo inteiro na mão.
     *
     * @return array{path: string, arquivado_em: string}|null
     */
    /**
     * Marca do arquivo que o PROVEDOR monta quando a origem não gera documento ("Este é um arquivo
     * de visualização de consulta sintetizado…"). Não é página nem documento do órgão: expõe a API
     * e diz "dados incompletos" como se o erro fosse nosso (lote 947).
     */
    public const MARCA_SINTETIZADO = 'arquivo de visualização de consulta sintetizado';

    public static function ehSintetizadoDoProvedor(string $texto): bool
    {
        return mb_stripos((string) preg_replace('/\s+/u', ' ', $texto), self::MARCA_SINTETIZADO) !== false;
    }

    /** O arquivo já guardado é o sintetizado do provedor? PDF pelo texto da 1ª página, HTML pelo corpo. */
    public static function arquivoEhSintetizado(string $path): bool
    {
        $disco = Storage::disk('local');
        if (! $disco->exists($path)) {
            return false;
        }
        $abs = $disco->path($path);
        $texto = str_ends_with(strtolower($path), '.pdf')
            ? (string) shell_exec('pdftotext -l 1 '.escapeshellarg($abs).' - 2>/dev/null')
            : (string) file_get_contents($abs, false, null, 0, 262144);

        return self::ehSintetizadoDoProvedor($texto);
    }

    /**
     * A origem respondeu e NÃO EMITIU (INDETERMINADO), e a peça de arquivo é NOSSA quando não há
     * documento da origem — qualquer fonte que emita certidão (menos duas etapas, que a Renovação aceita mas cujo
     * INDETERMINADO é o pedido estornado). Ver `RenovacaoCertidao::fonteEmiteCertidao()`.
     */
    public static function pedeComprovanteSemEmissao(string $chave, array $bloco, ?string $statusResposta = null): bool
    {
        // Falha NOSSA também sai INDETERMINADO no bloco; comprovar "a origem respondeu" ali seria
        // falso. Ver `RenovacaoCertidao::origemRespondeu()` e `blocoSemEmissao()`.
        return \App\Support\Monitoramento\RenovacaoCertidao::blocoSemEmissao($bloco)
            && \App\Support\Monitoramento\RenovacaoCertidao::origemRespondeu($statusResposta)
            && \App\Support\Monitoramento\RenovacaoCertidao::fonteEmiteCertidao($chave)
            && ! app(FonteRegistry::class)->get($chave) instanceof FonteDuasEtapas;
    }

    /**
     * Comprovante NOSSO do "sem emissão": veredito "Sem emissão", a mensagem literal da origem e o
     * mesmo "o que fazer" do card. Usado pelo motor e pelo `comprovantes:sem-emissao` (antigos).
     *
     * @return array{path: string, arquivado_em: string}|null
     */
    public function arquivarSemEmissao(
        int $userId,
        string $chave,
        string $documento,
        string $alvoNome,
        string $mensagem,
        ?string $uf,
        mixed $consultadoEm,
    ): ?array {
        return $this->arquivarEvidenciaNadaConsta($userId, $chave, self::rotuloFonte($chave, $documento), [
            'documento' => $documento,
            'alvo_nome' => $alvoNome,
            'mensagem' => $mensagem,
            'consultado_em' => $consultadoEm,
            'sem_emissao' => true,
            'nota' => app(ResultadoDetalhePresenter::class)->notaSemEmissao($chave, $uf),
        ]);
    }

    /**
     * @param  bool  $recusarSintetizado  devolve null, sem guardar nada, quando o que veio é o
     *                                    arquivo sintetizado do provedor ({@see MARCA_SINTETIZADO})
     */
    public function arquivar(?string $url, int $userId, ?string $rotulo = null, ?int $tamanhoMaximoBytes = null, bool $recusarSintetizado = false): ?array
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        if (! config('consultas.comprovantes.arquivar', true)) {
            return null;
        }

        $maximo = $tamanhoMaximoBytes ?? self::TAMANHO_MAXIMO_BYTES;
        $temporario = null;

        try {
            $temporario = tempnam(sys_get_temp_dir(), 'comprovante_');
            if ($temporario === false) {
                $this->avisar('não foi possível criar arquivo temporário', $userId);

                return null;
            }

            // Timeout proporcional ao teto: 20 s baixam um recibo, não 47 MB de matrícula digitalizada.
            $segundos = max(20, (int) ceil($maximo / (1024 * 1024)) * 2);

            // Corte ANTECIPADO pelo `Content-Length`: aborta a transferência assim que os cabeçalhos
            // chegam, sem puxar o corpo inteiro para depois recusá-lo. É só um atalho de banda — o
            // gate de verdade é o tamanho medido no disco, logo abaixo, porque origem nenhuma é
            // obrigada a declarar tamanho (e a que declara pode mentir).
            $excedeuDeclarado = 0;
            $aoReceberCabecalhos = function ($resposta) use ($maximo, &$excedeuDeclarado) {
                $declarado = (int) ($resposta->getHeaderLine('Content-Length') ?: 0);
                if ($declarado > $maximo) {
                    $excedeuDeclarado = $declarado;

                    throw new \RuntimeException('comprovante acima do teto declarado');
                }
            };

            try {
                $response = Http::timeout($segundos)
                    ->withOptions(['on_headers' => $aoReceberCabecalhos])
                    ->sink($temporario)
                    ->get($url);
            } catch (\Throwable $e) {
                if ($excedeuDeclarado === 0) {
                    throw $e;
                }

                $this->avisar($this->motivoExcesso($maximo), $userId, ['tamanho_bytes' => $excedeuDeclarado]);

                return null;
            }

            if (! $response->successful()) {
                $this->avisar('resposta HTTP sem sucesso', $userId, [
                    'status' => $response->status(),
                ]);

                return null;
            }

            clearstatcache(true, $temporario);
            $tamanho = (int) @filesize($temporario);

            if ($tamanho === 0) {
                $this->avisar('arquivo vazio', $userId);

                return null;
            }
            if ($tamanho > $maximo) {
                $this->avisar($this->motivoExcesso($maximo), $userId, [
                    'tamanho_bytes' => $tamanho,
                ]);

                return null;
            }

            $extensao = $this->extensao((string) $response->header('Content-Type'), $url);

            if ($recusarSintetizado && $extensao !== 'pdf'
                && self::ehSintetizadoDoProvedor((string) file_get_contents($temporario, false, null, 0, 262144))) {
                return null;
            }

            // Comprovante HTML (SEFAZ-SP, Caixa/FGTS etc.) vira PDF pra o download ser sempre PDF.
            // Conversão falha → guarda o HTML original (não perde a evidência). HTML é texto e cabe
            // na memória com folga; só ele volta a ser string.
            if ($extensao === 'html' && config('consultas.comprovantes.html_para_pdf', true)) {
                $pdf = $this->htmlParaPdf((string) file_get_contents($temporario), $userId);
                if ($pdf !== null) {
                    return $this->guardar($pdf, $userId, 'pdf', $rotulo);
                }
            }

            return $this->guardarArquivo($temporario, $userId, $extensao, $rotulo);
        } catch (\Throwable $e) {
            $this->avisar('falha inesperada no download', $userId, [
                'erro' => $e->getMessage(),
            ]);

            return null;
        } finally {
            if (is_string($temporario) && is_file($temporario)) {
                @unlink($temporario);
            }
        }
    }

    /**
     * Evidência SINTÉTICA, AUTORADA por nós, para consulta cujo desfecho não tem documento da origem.
     *
     * Dois casos, mesma peça:
     *   1. a fonte respondeu (billable) "nada consta" e não emitiu comprovante próprio — típico do
     *      612 em CEIS/CNEP/PGFN devedores/INPI/mandado;
     *   2. a origem pública **não emite documento NENHUM**, responde só uma tela (CETESB, SIAM/MG —
     *      ver `FonteSemComprovanteDaOrigem`). Aí o `$contexto` traz `registros` e `colunas`, e a
     *      tabela do que a origem devolveu vira o corpo do comprovante. Sem ela o cliente pagava,
     *      via 54 linhas na tela e ficava sem nada para arquivar (lote 372) — enquanto um "nada
     *      consta" saía com PDF, ou seja, quanto mais a consulta entregava, menos papel sobrava.
     *
     * Não é a certidão oficial do órgão (a fonte não a emitiu): é comprovante de que a consulta foi
     * feita, com data, fonte, alvo, resultado e a mensagem original da origem — carimbado OficialData.
     *
     * @param  array{documento?:string,alvo_nome?:string,mensagem?:string,codigo?:int,consultado_em?:string,registros?:array,colunas?:array,total_registros?:int,procedencia?:array,capturas?:array,fichas?:array,localizacoes?:array,sem_emissao?:bool,nota?:string}  $contexto
     * @return array{path: string, arquivado_em: string}|null
     */
    public function arquivarEvidenciaNadaConsta(
        int $userId,
        string $chaveFonte,
        string $rotulo,
        array $contexto = [],
    ): ?array {
        if (! config('consultas.comprovantes.arquivar', true)) {
            return null;
        }

        try {
            // Teto de linhas impressas. O corte é declarado no rodapé da tabela (a blade avisa
            // "exibindo N de M") — comprovante que trunca calado vira prova de um universo menor.
            $limite = max(1, (int) config('consultas.comprovantes.max_registros', 400));
            $registros = array_values(array_filter(
                (array) ($contexto['registros'] ?? []),
                fn ($r) => is_array($r) && $r !== [],
            ));

            $procedencia = array_values((array) ($contexto['procedencia'] ?? []));

            $pdf = \App\Support\PdfReport::render('reports.consulta-evidencia', [
                'fonteLabel' => $rotulo,
                'chaveFonte' => $chaveFonte,
                'documento' => (string) ($contexto['documento'] ?? ''),
                // Busca por telefone, placa, e-mail ou nome: o comprovante abre pelo termo
                // pesquisado e por quem a origem revelou, não por quem pediu.
                'busca' => is_array($contexto['busca'] ?? null) ? $contexto['busca'] : null,
                'alvoNome' => (string) ($contexto['alvo_nome'] ?? ''),
                'mensagemOrigem' => (string) ($contexto['mensagem'] ?? ''),
                'codigo' => $contexto['codigo'] ?? null,
                // A origem respondeu mas NÃO EMITIU (INDETERMINADO): o veredito é "Sem emissão",
                // nunca "Nada consta", e a nota diz onde o contribuinte vê o motivo.
                'semEmissao' => (bool) ($contexto['sem_emissao'] ?? false),
                'notaSemEmissao' => (string) ($contexto['nota'] ?? ''),
                'emitidoEm' => \App\Support\HoraBr::agora(),
                // A peça pode ser emitida DEPOIS da consulta (backfill de resultado já pago, como o
                // lote 628). Sem isto a linha "Data/hora da consulta" imprimia a hora da emissão e
                // o documento datava a consulta na hora errada.
                'consultadoEm' => \App\Support\HoraBr::de($contexto['consultado_em'] ?? null),
                // Origem que não emite documento (CETESB, SIAM): a tabela do que ela devolveu É o
                // comprovante. Ausente nas fontes de "nada consta", onde não há o que tabelar.
                'registros' => array_slice($registros, 0, $limite),
                'colunas' => (array) ($contexto['colunas'] ?? []),
                // A segunda forma do comprovante: seções de rótulo/valor, para o dado que não é
                // uma tabela de N linhas iguais. Ver o comentário no topo da blade.
                'fichas' => array_values((array) ($contexto['fichas'] ?? [])),
                // Satélite e fachada do endereço que a origem informou — leitura NOSSA, feita
                // depois, e por isso separada de `capturas` (que é a tela da origem).
                'localizacoes' => array_values((array) ($contexto['localizacoes'] ?? [])),
                'totalRegistros' => (int) ($contexto['total_registros'] ?? count($registros)),
                // De ONDE o dado veio: URL, método, params, HTTP, tamanho e SHA-256 de cada página.
                // É o que distingue "a OficialData afirma" de "este endereço devolveu isto às 14h".
                'procedencia' => $procedencia,
                // A tela da origem como ela aparece, renderizada dos MESMOS bytes cujo hash está
                // acima. Chega depois, pelo job de captura — o PDF sai antes, sem ela.
                'capturas' => array_values((array) ($contexto['capturas'] ?? [])),
                // 🔴 O SHA-256 da página entra no código de conferência DE PROPÓSITO. Sem ele o
                // código deriva só de identificadores (usuário, fonte, documento) e sai IGUAL em
                // duas consultas do mesmo alvo no mesmo dia — a conferência provaria "este código
                // saiu da OficialData", nunca "este comprovante é aquela consulta". Com ele, o
                // código muda quando os bytes da origem mudam, e a peça passa a se amarrar à
                // evidência que ela mesma imprime.
                'hashDoc' => \App\Support\PdfReport::hashDocumento(
                    $userId,
                    'evidencia',
                    $chaveFonte,
                    (string) ($contexto['documento'] ?? ''),
                    self::assinaturaDaOrigem($procedencia),
                ),
            ])->output();

            return $this->guardar($pdf, $userId, 'pdf', $rotulo);
        } catch (\Throwable $e) {
            $this->avisar('falha ao gerar evidência de nada consta', $userId, [
                'fonte' => $chaveFonte,
                'erro' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Comprovante da Pesquisa Prévia do ONR.
     *
     * A origem **não emite documento**: o PNB devolve JSON e nada mais — não há `site_receipt` como
     * na InfoSimples, nem PDF como no RI Digital. Sem isto, o cliente paga o emolumento e fica sem
     * nada para arquivar, anexar a um processo ou mostrar a quem contratou a diligência.
     *
     * 🔴 Gerado nos DOIS desfechos, não só no "nada consta" como a evidência genérica. Numa busca
     * de bens o resultado positivo é o mais caro e o mais citável — é a peça que aponta a matrícula
     * a penhorar —, e um achado sem documento de arquivo é o mesmo problema com o sinal trocado.
     *
     * @param  array<string,mixed>  $bloco  bloco normalizado da fonte
     * @return array{path: string, arquivado_em: string}|null
     */
    /**
     * Comprovante OFICIAL da Pesquisa Prévia: a tela do relatório do ONR, impressa pelo RPA.
     *
     * 🔴 É o equivalente ao `site_receipt` da InfoSimples — página da ORIGEM capturada, não peça
     * autorada por nós. Medido em 2026-08-20: o PNB não serve documento nenhum por API (nenhuma
     * chamada do bundle pede `responseType: blob`), então imprimir a tela é o comprovante de maior
     * qualidade que esta fonte admite. O próprio rodapé do ONR avisa que não vale como certidão.
     *
     * O RPA grava no volume compartilhado; aqui só ADOTAMOS o arquivo — o `guardar()` move para
     * comprovantes/ com rótulo e ULID, como qualquer outro. Falha vira null, e o chamador cai no
     * comprovante sintético: ficar sem peça nenhuma é pior que ficar com a nossa.
     */
    public function arquivarPesquisaPreviaOficial(int $userId, string $rotulo, string $caminhoRpa): ?array
    {
        return $this->adotarArquivoDoRpa($userId, $rotulo, $caminhoRpa);
    }

    /**
     * Adota um arquivo que o contêiner de RPA gravou no volume compartilhado.
     *
     * 🔴 O volume `app_storage` é o MESMO nos dois lados, mas o caminho NÃO é: o RPA o monta em
     * `/dados` e o Laravel em `/var/www/html/storage`. Guardar o absoluto do contêiner produz um
     * `arquivo_path` que não abre em lugar nenhum — foi o que aconteceu com as certidões do TJMG
     * até 2026-08-28: PDF gravado, do tamanho certo, e a tela devolvendo nada. Por isso a entrada
     * aqui é RELATIVA a `storage/app` e começa em `rpa/`.
     *
     * ⚠️ Também não é o disco `local`: no Laravel 11 a raiz dele é `storage/app/private`, e o
     * volume do contêiner cai em `storage/app/rpa` — fora dela. A leitura é por caminho absoluto
     * montado aqui, com confinamento conferido no caminho RESOLVIDO.
     */
    public function adotarArquivoDoRpa(int $userId, string $rotulo, string $caminhoRpa): ?array
    {
        if (! config('consultas.comprovantes.arquivar', true)) {
            return null;
        }
        // Caminho vem do container: confinado a rpa/ e sem travessia, porque é entrada externa.
        if (! str_starts_with($caminhoRpa, 'rpa/') || str_contains($caminhoRpa, '..')) {
            $this->avisar('caminho de comprovante oficial recusado', $userId, ['caminho' => $caminhoRpa]);

            return null;
        }

        try {
            // 🔴 NÃO é o disco `local`: no Laravel 11 a raiz dele é storage/app/private, e o volume
            // que o container monta cai em storage/app/rpa. Ler pelo disco devolvia sempre "não
            // existe" — com o arquivo ali, gravado, do tamanho certo.
            $base = storage_path('app');
            $absoluto = $base.DIRECTORY_SEPARATOR.$caminhoRpa;
            $real = realpath($absoluto);

            // Confinamento conferido no caminho RESOLVIDO: o teste de prefixo lá em cima é sobre a
            // string que o container mandou, este é sobre o arquivo que ela realmente aponta.
            if ($real === false || ! str_starts_with($real, $base.DIRECTORY_SEPARATOR.'rpa'.DIRECTORY_SEPARATOR)) {
                $this->avisar('comprovante oficial não encontrado no volume', $userId, ['caminho' => $caminhoRpa]);

                return null;
            }

            $bytes = (string) file_get_contents($real);

            return $this->arquivarBytes($bytes, $userId, 'pdf', $rotulo);
        } catch (\Throwable $e) {
            $this->avisar('falha ao adotar comprovante oficial da Pesquisa Prévia', $userId, [
                'caminho' => $caminhoRpa,
                'erro' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function arquivarPesquisaPrevia(int $userId, string $rotulo, array $bloco): ?array
    {
        if (! config('consultas.comprovantes.arquivar', true)) {
            return null;
        }

        try {
            $documento = (string) ($bloco['pesquisado_documento'] ?? '');

            // 🔴 QUANDO A ORIGEM INFORMA O ALCANCE, É ELA QUE MANDA.
            //
            // Este PDF é o único documento da busca NEGATIVA — o ONR só emite relatório quando há
            // cartório com ocorrência. E "nada consta" só vale como prova se vier com o alcance da
            // busca. Contar por conta própria pedia ao cliente que confiasse na nossa aritmética;
            // com `estatisticas` da origem, o número é reconciliável contra o ONR.
            $origem = (array) ($bloco['origem'] ?? []);
            $estatisticas = (array) ($origem['estatisticas'] ?? []);
            $recibo = (array) ($origem['recibo'] ?? []);

            $cobertura = (array) ($bloco['cobertura'] ?? []);

            if ($estatisticas !== []) {
                $cobertura['cartorios_consultados'] = $estatisticas['qtd_cartorios_pesquisados']
                    ?? ($cobertura['cartorios_consultados'] ?? null);
                $cobertura['indisponiveis'] = $estatisticas['qtd_cartorios_indisponiveis']
                    ?? ($cobertura['indisponiveis'] ?? 0);
                $cobertura['cidades_consultadas'] = $estatisticas['qtd_cidades_pesquisadas'] ?? null;
                $cobertura['com_ocorrencia'] = $estatisticas['qtd_cartorios_com_ocorrencias'] ?? null;
                $cobertura['sem_ocorrencia'] = $estatisticas['qtd_cartorios_sem_ocorrencias'] ?? null;
                // A PROCEDÊNCIA vai impressa: quem lê o documento precisa saber se o número é da
                // origem ou nosso, e não deduzir.
                $cobertura['numeros_da_origem'] = true;
            }

            // 🔴 TETO DE LINHAS NO PDF (2026-11-24, lote 1174). O dompdf cresce mais que linear com a
            // tabela: 200 linhas = 64 MB, 400 = 110 MB, 800 estoura os 256 MB. OOM é FATAL, o catch
            // abaixo não pega, o worker morre e a entrega tardia nunca grava o card (a SABESP trouxe
            // 1.810 matrículas e matou worker 9 vezes). A lista completa fica no card.
            $imoveisTodos = array_values((array) ($bloco['imoveis'] ?? []));
            $imoveisNoPdf = array_slice($imoveisTodos, 0, self::PESQUISA_PREVIA_LINHAS_PDF);

            $pdf = \App\Support\PdfReport::render('reports.pesquisa-previa-onr', [
                'imoveisTotal' => count($imoveisTodos),
                'ocorrencia' => (bool) ($bloco['ocorrencia'] ?? false),
                'totalRegistros' => (int) ($bloco['total_registros'] ?? 0),
                'mensagem' => (string) ($bloco['mensagem'] ?? ''),
                'pesquisadoNome' => (string) ($bloco['pesquisado_nome'] ?? ''),
                'pesquisadoDocumento' => $documento,
                'solicitante' => (string) ($bloco['solicitante'] ?? ''),
                'uf' => (string) ($bloco['uf'] ?? ''),
                'protocolo' => (string) ($bloco['protocolo'] ?? ''),
                'dataPesquisa' => (string) ($bloco['data_pesquisa'] ?? ''),
                'imoveis' => array_map(fn ($i) => [
                    'matricula' => (string) (((array) $i)['matricula'] ?? ''),
                    'cartorio' => (string) (((array) $i)['cartorio'] ?? ''),
                    'cns' => (string) (((array) $i)['cns'] ?? ''),
                    'uf' => (string) (((array) $i)['uf'] ?? ''),
                    'acervo_incompleto' => (bool) (((array) $i)['acervo_incompleto'] ?? false),
                    'indisponivel' => (bool) (((array) $i)['indisponivel'] ?? false),
                ], $imoveisNoPdf),
                'cobertura' => $cobertura,
                // Recibo do emolumento: prova de que o ato foi pago, com a data que o ONR registrou.
                // A InfoSimples não entrega isto em fonte nenhuma — aqui dá, então vai.
                'recibo' => [
                    'valor' => (string) ($recibo['valor'] ?? ''),
                    'data_efetivacao' => (string) ($recibo['data_efetivacao'] ?? ''),
                    'protocolo' => (string) ($recibo['protocolo'] ?? ''),
                ],
                'finalidade' => (string) ($estatisticas['finalidade'] ?? ''),
                // Proveniência do nome e situação na origem: numa peça de auditoria, "quem afirmou
                // isto" vale tanto quanto o dado.
                'nomeDigitadoManualmente' => (bool) ($bloco['nome_digitado_manualmente'] ?? false),
                'statusOrigem' => (string) ($bloco['status_origem'] ?? ''),
                'provisorio' => (bool) ($bloco['provisorio'] ?? false),
                'emitidoEm' => \App\Support\HoraBr::agora(),
                // Hash pelo PROTOCOLO, não pela data: o mesmo pedido do ONR gera sempre o mesmo
                // código de verificação, mesmo se o PDF for reemitido.
                'hashDoc' => \App\Support\PdfReport::hashDocumento(
                    $userId, 'pesquisa-previa', (string) ($bloco['protocolo'] ?? ''), $documento,
                ),
            ])->output();

            return $this->guardar($pdf, $userId, 'pdf', $rotulo);
        } catch (\Throwable $e) {
            $this->avisar('falha ao gerar comprovante da Pesquisa Prévia', $userId, [
                'protocolo' => $bloco['protocolo'] ?? null,
                'erro' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Comprovante da participação societária pelo dump da RFB.
     *
     * A origem **não emite documento nenhum**: são os Dados Abertos do CNPJ, um CSV republicado
     * mensalmente. Não há `site_receipt` como na InfoSimples, não há protocolo, não há certidão de
     * participações societárias na Receita — não existe, para nenhum fornecedor, peça oficial que
     * responda "em que empresas este CPF é sócio". Sem este PDF o cliente paga a consulta e fica
     * sem nada para anexar a um processo ou entregar a quem contratou a diligência.
     *
     * 🔴 Gerado nos DOIS desfechos, como o da Pesquisa Prévia e ao contrário da evidência genérica
     * de "nada consta". Numa busca de bens o achado positivo é o resultado mais citável — é a
     * empresa cujas cotas se penhora —, e deixá-lo sem documento é o mesmo defeito com o sinal
     * trocado. Foi o que aconteceu nos lotes 346 e 347 (2026-08-20): o negativo saiu com PDF e o
     * positivo, com a empresa achada, saiu sem peça alguma.
     *
     * O que substitui a fé pública que este documento não tem é o ALCANCE impresso: competência da
     * base, critério de casamento e grau de confiança. Sem esses três, nem o achado é aferível nem
     * a ausência vale como prova.
     *
     * @param  array<string,mixed>  $bloco  bloco normalizado da fonte
     * @param  array{documento?:string,alvo_nome?:string}  $contexto
     * @return array{path: string, arquivado_em: string}|null
     */
    public function arquivarParticipacaoSocietaria(
        int $userId,
        string $rotulo,
        array $bloco,
        array $contexto = [],
    ): ?array {
        if (! config('consultas.comprovantes.arquivar', true)) {
            return null;
        }

        try {
            $documento = (string) ($contexto['documento'] ?? '');
            $ativas = array_values((array) ($bloco['participacoes'] ?? []));
            $encerradas = array_values((array) ($bloco['encerradas'] ?? []));
            $total = count($ativas) + count($encerradas);
            $detalhadas = (int) ($bloco['detalhadas'] ?? 0);

            $pdf = \App\Support\PdfReport::render('reports.participacao-societaria', [
                'totalRegistros' => $total,
                'mensagem' => (string) ($bloco['mensagem'] ?? ''),
                'alvoNome' => (string) ($contexto['alvo_nome'] ?? ''),
                // Documento pontuado: é o que se confere contra a petição, e 11 dígitos corridos
                // se lê errado.
                'documento' => $this->documentoFormatado($documento),
                'competencia' => $this->competenciaBr($bloco['competencia'] ?? null),
                'confianca' => ($bloco['confianca'] ?? 'INDICIO') === 'INDICIO'
                    ? 'Indício, não é prova de titularidade'
                    : (string) $bloco['confianca'],
                // O critério muda com o tipo de documento, e é ele que explica por que o resultado
                // é indício: CNPJ de sócio a Receita publica inteiro, CPF ela mascara.
                'criterio' => strlen(Documento::normalizar($documento) ?? '') === 14
                    ? 'CNPJ do sócio, publicado sem máscara pela Receita: chave exata'
                    : 'Máscara do CPF publicada pela Receita (6 dígitos do meio) somada ao nome completo',
                'ativas' => array_map(fn ($p) => $this->linhaParticipacaoPdf((array) $p), $ativas),
                'encerradas' => array_map(fn ($p) => $this->linhaParticipacaoPdf((array) $p), $encerradas),
                // Só imprime o corte quando ele existe: "1 de 1" em toda consulta é ruído, e omitir
                // um corte real faria a empresa sem ficha parecer empresa sem dados na origem.
                'detalhadas' => $total > 0 && $detalhadas < $total ? $detalhadas : null,
                'emitidoEm' => \App\Support\HoraBr::agora(),
                // Hash pela COMPETÊNCIA, não pela data de emissão: reemitir o comprovante da mesma
                // consulta sobre a mesma carga mensal devolve o mesmo código de verificação.
                'hashDoc' => \App\Support\PdfReport::hashDocumento(
                    $userId, 'participacao-societaria', (string) ($bloco['competencia'] ?? ''), $documento,
                ),
            ])->output();

            return $this->guardar($pdf, $userId, 'pdf', $rotulo);
        } catch (\Throwable $e) {
            $this->avisar('falha ao gerar comprovante de participação societária', $userId, [
                'competencia' => $bloco['competencia'] ?? null,
                'erro' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Uma participação achatada para a tabela do PDF. Tudo o que a ficha da minhareceita trouxe
     * entra: campo pago (ou grátis, mas já em mãos) que não aparece é dado que o cliente pediu e
     * não recebeu.
     *
     * @param  array<string,mixed>  $p
     * @return array<string,string>
     */
    private function linhaParticipacaoPdf(array $p): array
    {
        $qualificacao = trim((string) ($p['qualificacao_descricao'] ?? ''));
        if ($qualificacao === '') {
            $codigo = trim((string) ($p['qualificacao'] ?? ''));
            $qualificacao = $codigo !== '' ? "Qualificação {$codigo}" : '';
        }

        // Linha de ficha: o que a empresa É, em uma frase. Fica sob a razão social na tabela.
        $ficha = implode(' · ', array_filter([
            ucfirst(trim((string) ($p['matriz_filial'] ?? ''))),
            trim((string) ($p['porte'] ?? '')),
            trim((string) ($p['natureza_juridica'] ?? '')),
            is_numeric($p['capital_social'] ?? null)
                ? 'capital '.\App\Support\Dinheiro::brl((float) $p['capital_social'])
                : null,
            ($abertura = $this->dataBr($p['data_inicio_atividade'] ?? null)) !== null
                ? 'aberta em '.$abertura
                : null,
            ! empty($p['simples_nacional']) ? 'Simples Nacional' : null,
            ! empty($p['mei']) ? 'MEI' : null,
            trim((string) ($p['cnae_principal'] ?? '')),
        ]));

        $socios = array_filter(array_map(static function ($socio): ?string {
            $s = (array) $socio;
            $nome = trim((string) ($s['nome'] ?? ''));
            $qualif = trim((string) ($s['qualificacao'] ?? ''));

            return $nome === '' ? null : ($qualif !== '' ? "{$nome} ({$qualif})" : $nome);
        }, (array) ($p['socios'] ?? [])));

        $totalSocios = (int) ($p['total_socios'] ?? count($socios));
        $restantes = max(0, $totalSocios - count($socios));

        $cnpj = \App\Support\Cnpj::digitos((string) ($p['cnpj'] ?? ''));

        return [
            'cnpj' => $cnpj !== '' ? \App\Support\Cnpj::formatar($cnpj) : '',
            'razao_social' => trim((string) ($p['razao_social'] ?? '')),
            'nome_fantasia' => trim((string) ($p['nome_fantasia'] ?? '')),
            'ficha' => $ficha,
            'endereco' => trim((string) ($p['endereco'] ?? '')),
            'socios' => $socios === []
                ? ''
                : implode('; ', $socios).($restantes > 0 ? " (e mais {$restantes} de {$totalSocios})" : ''),
            'qualificacao' => $qualificacao,
            'data_entrada' => (string) ($this->dataBr($p['data_entrada'] ?? null) ?? ''),
            'situacao_cadastral' => trim((string) ($p['situacao_cadastral'] ?? '')),
            'saida_detectada_em' => (string) ($this->competenciaBr($p['saida_detectada_em'] ?? null) ?? ''),
        ];
    }

    /** CPF/CNPJ pontuado — é o que se confere contra a petição; 11 dígitos corridos se lê errado. */
    private function documentoFormatado(string $documento): string
    {
        $digitos = Documento::normalizar($documento) ?? '';

        return match (strlen($digitos)) {
            11 => \App\Support\Cpf::formatar($digitos),
            14 => \App\Support\Cnpj::formatar($digitos),
            default => $documento,
        };
    }

    /** "2026-07" da carga mensal da RFB vira "07/2026"; qualquer outra coisa passa como veio. */
    private function competenciaBr(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        if ($texto === '') {
            return null;
        }

        return preg_match('/^(\d{4})-(\d{2})$/', $texto, $m) === 1 ? "{$m[2]}/{$m[1]}" : $texto;
    }

    /** Data ISO da base da RFB em pt-BR; devolve o original quando não é data legível. */
    private function dataBr(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        if ($texto === '') {
            return null;
        }

        return \App\Support\DataBr::parse($texto)?->format('d/m/Y') ?? $texto;
    }

    /**
     * Arquiva a PÁGINA CRUA que a origem devolveu, do jeito que ela veio.
     *
     * 🔴 Não converte para PDF, ao contrário do `arquivarBytes()`: o valor desta peça são os BYTES
     * ORIGINAIS, que o SHA-256 impresso no comprovante amarra. Passar pelo dompdf produziria um
     * documento nosso a partir do documento deles e quebraria essa amarração — a versão legível
     * para humano já existe, é a imagem da tela dentro do comprovante.
     *
     * Vale só para origem sem documento próprio (CETESB, SIAM/MG). Quem tem `site_receipt` já
     * entrega peça da origem e passa pelo `arquivar()`.
     *
     * @return array{path: string, arquivado_em: string}|null
     */
    /**
     * Assinatura das páginas que a origem devolveu — o que amarra o código de conferência à
     * EVIDÊNCIA, e não só ao par (fonte, documento).
     *
     * Entram as páginas de resultado na ordem em que foram recebidas. A regeneração do comprovante
     * (o job que anexa a imagem da tela) recebe a MESMA procedência e produz o mesmo valor, então o
     * código não muda quando só a foto chega — muda quando a origem responde outra coisa.
     *
     * @param  list<array<string, mixed>>  $procedencia
     */
    private static function assinaturaDaOrigem(array $procedencia): string
    {
        $hashes = [];

        foreach ($procedencia as $pagina) {
            $sha = is_array($pagina) ? trim((string) ($pagina['sha256'] ?? '')) : '';

            if ($sha !== '') {
                $hashes[] = $sha;
            }
        }

        return $hashes === [] ? '' : substr(hash('sha256', implode('|', $hashes)), 0, 16);
    }

    public function arquivarPaginaOrigem(string $html, int $userId, string $rotulo, string $formato = 'html'): ?array
    {
        if (! config('consultas.comprovantes.arquivar', true)
            || ! config('consultas.comprovantes.paginas_origem.arquivar', true)) {
            return null;
        }

        if (trim($html) === '') {
            return null;
        }

        $maximo = max(0, (int) config('consultas.comprovantes.paginas_origem.max_bytes_pagina', 2_000_000));
        if (strlen($html) > $maximo) {
            $this->avisar('página da origem acima do teto', $userId, ['tamanho_bytes' => strlen($html)]);

            return null;
        }

        try {
            // Origem que fala API não devolve tela: o bruto é JSON e precisa da extensão certa,
            // senão o arquivo do acervo do cliente mente sobre o próprio conteúdo.
            $extensao = in_array($formato, ['html', 'json'], true) ? $formato : 'html';

            return $this->guardar($html, $userId, $extensao, $rotulo);
        } catch (\Throwable $e) {
            $this->avisar('falha ao arquivar página da origem', $userId, ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Arquiva um conteúdo JÁ EM BYTES (não uma URL) — ex.: PDF de certidão que chegou por e-mail
     * na trilha de 2 etapas (docs/verticais/advocacia/certidoes.md). Respeita o kill-switch e
     * o teto de 10 MB, como o download por URL.
     *
     * @return array{path: string, arquivado_em: string}|null
     */
    public function arquivarBytes(string $conteudo, int $userId, string $extensao = 'pdf', ?string $rotulo = null, ?int $tamanhoMaximoBytes = null): ?array
    {
        if (! config('consultas.comprovantes.arquivar', true)) {
            return null;
        }
        if ($conteudo === '') {
            $this->avisar('conteúdo vazio', $userId);

            return null;
        }

        // Mesmo teto por fonte do `arquivar()`: a certidão que chega por e-mail é o documento
        // comprado, e escaneada ela passa dos 10 MB de comprovante como qualquer outra.
        $maximo = $tamanhoMaximoBytes ?? self::TAMANHO_MAXIMO_BYTES;

        if (strlen($conteudo) > $maximo) {
            $this->avisar($this->motivoExcesso($maximo), $userId, ['tamanho_bytes' => strlen($conteudo)]);

            return null;
        }

        try {
            // Bytes já em HTML (defensivo — a trilha e-mail costuma entregar PDF): converte pra PDF.
            if ($extensao === 'html' && config('consultas.comprovantes.html_para_pdf', true)) {
                $pdf = $this->htmlParaPdf($conteudo, $userId);
                if ($pdf !== null) {
                    return $this->guardar($pdf, $userId, 'pdf', $rotulo);
                }
            }

            return $this->guardar($conteudo, $userId, $extensao, $rotulo);
        } catch (\Throwable $e) {
            $this->avisar('falha ao gravar bytes', $userId, ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Converte o HTML de um comprovante (página do próprio órgão) em PDF via dompdf, pra o download
     * vir sempre como PDF — fontes tipo SEFAZ-SP e Caixa/FGTS entregam o comprovante em HTML, não PDF.
     * Remoto habilitado com timeout curto: puxa o CSS/imagens do órgão resolvidos pelo <base href>
     * da própria página (é o que dá o brasão e o layout oficial). Best-effort: null em falha — o
     * chamador guarda o HTML original pra não perder a evidência.
     */
    /**
     * Backfill: reconverte um comprovante HTML JÁ arquivado no disco local (`comprovantes/{user}/…
     * .html`) num novo PDF, devolvendo o novo path (mesmo rótulo/pasta, ULID novo). NÃO apaga o
     * HTML antigo nem mexe em referências — quem chama (comando `comprovantes:html-para-pdf`)
     * troca os ponteiros e só então apaga. Null se o path é inválido, o arquivo sumiu ou a
     * conversão falhou.
     */
    public function reconverterHtmlParaPdf(string $htmlPath): ?string
    {
        if (! str_starts_with($htmlPath, 'comprovantes/')
            || ! str_ends_with($htmlPath, '.html')
            || str_contains($htmlPath, '..')) {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($htmlPath)) {
            return null;
        }

        $userId = (int) (explode('/', $htmlPath)[1] ?? 0);
        $pdf = $this->htmlParaPdf((string) $disk->get($htmlPath), $userId);
        if ($pdf === null) {
            return null;
        }

        $arq = $this->guardar($pdf, $userId, 'pdf', self::rotuloDePath($htmlPath));

        return $arq['path'] ?? null;
    }

    /**
     * CSS injetado ANTES do HTML do órgão, para o dompdf não estourar a largura do A4.
     *
     * 🔴 Sem isto o comprovante sai CORTADO À DIREITA. Medido no INPI em 2026-08-15: a página usa
     * tabelas de largura fixa em pixel, o dompdf as respeita, e o que passa da margem simplesmente
     * some — "para voltar a Pes…", "que será subm…". Um comprovante truncado é pior que nenhum:
     * parece íntegro e vai anexado a uma petição com o texto faltando.
     *
     * `table-layout: fixed` é o que de fato dobra a tabela do órgão; `!important` porque o HTML
     * traz `width` como ATRIBUTO e inline. Fica antes do documento para o estilo do órgão poder
     * sobrescrever o que não for `!important` — não queremos redesenhar a página, só couraçá-la.
     */
    /**
     * Insere a couraça DEPOIS do `<head>`, não antes do documento.
     *
     * 🔴 Concatenar `<style>` na frente empurra o `<!DOCTYPE html>` para o meio do texto: ele deixa
     * de ser doctype e o parser pode cair em quirks mode, mudando as métricas de caixa do dompdf em
     * TODO comprovante. Sem `<head>` reconhecível, cai no começo — melhor que perder o estilo.
     */
    private function comCouraca(string $html): string
    {
        $couraca = $this->couracaDeLargura();
        $trocas = 0;
        $comHead = preg_replace('/<head\b[^>]*>/i', '$0'.$couraca, $html, 1, $trocas);

        return $trocas > 0 ? (string) $comHead : $couraca.$html;
    }

    private function couracaDeLargura(): string
    {
        return '<style>'
            .'@page{margin:8mm}'
            .'html,body{width:auto!important;max-width:100%!important;margin:0!important;padding:0!important}'
            .'table{max-width:100%!important;width:100%!important;table-layout:fixed!important}'
            .'td,th{word-wrap:break-word!important;overflow-wrap:break-word!important}'
            .'img{max-width:100%!important;height:auto!important}'
            .'pre{white-space:pre-wrap!important;word-wrap:break-word!important}'
            .'</style>';
    }

    private function htmlParaPdf(string $html, int $userId): ?string
    {
        $html = self::semFolhasBloqueadas($html);
        $pdf = $this->renderizarPdf($this->comCouraca($html), $userId);

        // 🔴 CSS do órgão pode APAGAR o comprovante inteiro. Medido em produção em 2026-08-22
        // (lote 357, `cadastro_pf`): o Comprovante de Situação Cadastral no CPF traz um `<link>`
        // para o tema institucional do portal da Receita (`www.receita.fazenda.gov.br/tema/`, 9
        // arquivos e ~200 KB de CSS de site Plone). Aplicado a um documento que não é página do
        // portal, o resultado foi um A4 totalmente BRANCO de 1.247 bytes — entregue ao cliente que
        // pagou pela consulta, com a mesma cara de um comprovante válido no card e em Meus Arquivos.
        //
        // A folha de estilo do próprio comprovante (relativa, resolvida pelo `<base href>`) é leve e
        // correta; quem destrói é a do PORTAL que o hospeda. Como não dá para saber de antemão qual
        // `<link>` de qual órgão faz isso, o gate é o RESULTADO: se nada foi desenhado, refaz sem
        // folha de estilo externa nenhuma. O `<style>` inline e as imagens continuam — na medição,
        // a segunda passada devolveu o comprovante completo, brasão incluído.
        if ($pdf !== null && ! $this->pdfTemConteudo($pdf)) {
            $this->avisar('comprovante saiu em branco; refazendo sem CSS externo', $userId);

            // Dois degraus, do menos destrutivo ao mais: primeiro só as folhas de OUTRO host (o
            // tema do portal), que preserva a do próprio comprovante — no lote 357 é ela que dá
            // arial e a centralização dos campos. Só se isso também sair branco é que cai para
            // "nenhuma folha externa", onde o documento fica com a tipografia padrão do dompdf.
            foreach ([$this->semFolhasDeOutroHost($html), $this->semFolhasExternas($html)] as $tentativa) {
                $refeito = $this->renderizarPdf($this->comCouraca($tentativa), $userId);

                // Só troca se a passada realmente desenhou algo: um branco no lugar de outro branco
                // perderia o layout do órgão sem ganhar nada.
                if ($refeito !== null && $this->pdfTemConteudo($refeito)) {
                    return $refeito;
                }
            }
        }

        return $pdf;
    }

    /**
     * Remove as folhas de estilo servidas por um host DIFERENTE do documento — tipicamente o tema
     * institucional do portal que hospeda o comprovante, que é o que apaga a página. A folha do
     * próprio comprovante costuma ser relativa (resolvida pelo `<base href>`) e fica de pé.
     *
     * Sem `<base href>` não há host de referência: aí toda folha absoluta conta como de fora, o que
     * é o palpite certo — um comprovante autocontido não depende de CSS de terceiro para ser legível.
     */
    private function semFolhasDeOutroHost(string $html): string
    {
        $hostBase = '';
        if (preg_match('#<base\b[^>]*href\s*=\s*["\']?([^"\'>\s]+)#i', $html, $m)) {
            $hostBase = strtolower((string) (parse_url($m[1], PHP_URL_HOST) ?: ''));
        }

        return (string) preg_replace_callback(
            '#<link\b[^>]*>#i',
            function (array $tag) use ($hostBase): string {
                $bruto = $tag[0];
                if (! preg_match('#\b(?:rel\s*=\s*["\']?stylesheet|type\s*=\s*["\']?text/css)#i', $bruto)) {
                    return $bruto;
                }
                if (! preg_match('#\bhref\s*=\s*["\']?([^"\'>\s]+)#i', $bruto, $m)) {
                    return $bruto;
                }

                // `//host/x.css` herda o esquema da página: sem prefixo, `parse_url` leria "//host"
                // como caminho e o tema do portal (que usa essa grafia) passaria batido.
                $href = str_starts_with($m[1], '//') ? 'https:'.$m[1] : $m[1];
                $host = strtolower((string) (parse_url($href, PHP_URL_HOST) ?: ''));

                // Relativa (sem host) é do próprio documento — sempre fica.
                return ($host === '' || $host === $hostBase) ? $bruto : '';
            },
            $html,
        );
    }

    private function renderizarPdf(string $html, int $userId): ?string
    {
        try {
            $contexto = stream_context_create([
                'http' => ['timeout' => 6, 'follow_location' => 0],
                'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
            ]);

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)
                ->setPaper('a4', 'portrait')
                ->setOptions([
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled' => true,
                    'isJavascriptEnabled' => false,
                    'httpContext' => $contexto,
                    'defaultFont' => 'DejaVu Sans',
                ])
                ->output();

            return $pdf !== '' ? $pdf : null;
        } catch (\Throwable $e) {
            \App\Support\Pdf\ConfiguracaoDompdf::restaurar();
            $this->avisar('falha ao converter comprovante HTML em PDF', $userId, ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Tira as folhas de `consultas.comprovantes.css_bloqueado` — as que o dompdf não consegue
     * renderizar dentro do limite de memória. Preventivo de propósito: o estouro é fatal e não deixa
     * o fallback de `htmlParaPdf` agir depois.
     */
    public static function semFolhasBloqueadas(string $html): string
    {
        $trechos = array_filter(array_map('strval', (array) config('consultas.comprovantes.css_bloqueado', [])));

        if ($trechos === []) {
            return $html;
        }

        $alternativas = implode('|', array_map(fn ($t) => preg_quote($t, '#'), $trechos));

        return (string) preg_replace(
            '#<link\b(?=[^>]*\bhref\s*=\s*["\']?[^"\'>\s]*(?:'.$alternativas.'))[^>]*>#i',
            '',
            $html,
        );
    }

    /**
     * Remove as folhas de estilo EXTERNAS (`<link rel="stylesheet">`), preservando `<style>` inline,
     * imagens e o texto. É a rede de segurança de `htmlParaPdf`, não o caminho normal: sem CSS o
     * comprovante fica com a tipografia padrão, o que é infinitamente melhor que uma folha em branco.
     */
    private function semFolhasExternas(string $html): string
    {
        // Casa `<link>` com `rel="stylesheet"` em qualquer ordem de atributo, e também o `<link>`
        // sem `rel` mas com `type="text/css"` (grafia antiga, comum nesses portais).
        return (string) preg_replace(
            '#<link\b(?=[^>]*\b(?:rel\s*=\s*["\']?stylesheet|type\s*=\s*["\']?text/css))[^>]*>#i',
            '',
            $html,
        );
    }

    /**
     * O PDF desenhou alguma coisa? Conta os operadores de desenho de texto (`Tj`/`TJ`) e de imagem
     * (`Do`) nos content streams, descomprimindo o que estiver em FlateDecode (zlib nativo — nada
     * de dependência nova, que em prod entra só no rebuild da imagem).
     *
     * Estrutural, não heurística de tamanho: página sem nada renderizado tem ZERO operadores, e
     * qualquer conteúdo real produz dezenas. Na medição do lote 357: 0 no branco, 35 no bom.
     * Na dúvida (stream ilegível, PDF de origem desconhecida) devolve `true` — o fallback só deve
     * disparar com prova de que a página está vazia.
     */
    private function pdfTemConteudo(string $pdf): bool
    {
        if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m)) {
            return true;
        }

        $ilegivel = false;

        foreach ($m[1] as $stream) {
            $claro = @gzuncompress($stream);
            if ($claro === false) {
                $claro = @gzinflate($stream);
            }

            if ($claro === false) {
                // Sobrou binário que não é zlib: ou é `compress` desligado (texto plano de
                // operadores) ou é um objeto embutido em outro filtro — JPEG via DCTDecode, por
                // exemplo. No segundo caso alguma coisa FOI desenhada, então não dá para chamar a
                // página de vazia.
                if ($this->pareceTexto($stream)) {
                    $claro = $stream;
                } else {
                    $ilegivel = true;

                    continue;
                }
            }

            if (preg_match('/\bT[jJ]\b|\bDo\b/', $claro) === 1) {
                return true;
            }
        }

        // Nenhum operador encontrado, mas havia stream que não deu para ler: sem prova de página
        // vazia, o documento do órgão fica como está.
        return $ilegivel;
    }

    /** Stream legível como operadores PDF (texto imprimível), e não um binário embutido. */
    private function pareceTexto(string $stream): bool
    {
        return $stream !== '' && ! str_contains($stream, "\0")
            && preg_match('/[^\x09\x0A\x0D\x20-\x7E]/', $stream) !== 1;
    }

    /**
     * Grava o conteúdo já baixado/gerado no disco local com o path canônico rotulado.
     *
     * @return array{path: string, arquivado_em: string}|null
     */
    /**
     * Mesma gravação do {@see self::guardar()}, mas por STREAM a partir de um arquivo local — é o
     * que evita carregar dezenas de MB de matrícula na memória do worker.
     *
     * @return array{path: string, arquivado_em: string}|null
     */
    private function guardarArquivo(string $arquivoLocal, int $userId, string $extensao, ?string $rotulo): ?array
    {
        $agora = now();
        $path = $this->caminho($userId, $extensao, $rotulo, $agora);

        $stream = @fopen($arquivoLocal, 'rb');
        if ($stream === false) {
            $this->avisar('não foi possível ler o arquivo temporário', $userId);

            return null;
        }

        try {
            if (! Storage::disk('local')->writeStream($path, $stream)) {
                $this->avisar('storage recusou a gravação', $userId);

                return null;
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return [
            'path' => $path,
            'arquivado_em' => $agora->toIso8601String(),
        ];
    }

    /** Caminho canônico do arquivo no disco privado — fonte única das duas gravações. */
    private function caminho(int $userId, string $extensao, ?string $rotulo, \Illuminate\Support\Carbon $agora): string
    {
        $base = $this->sanitizarRotulo($rotulo);

        return sprintf(
            'comprovantes/%d/%s/%s/%s%s.%s',
            $userId,
            $agora->format('Y'),
            $agora->format('m'),
            $base !== '' ? $base.'__' : '',
            Str::ulid(),
            $extensao,
        );
    }

    private function guardar(string $conteudo, int $userId, string $extensao, ?string $rotulo): ?array
    {
        $agora = now();
        $path = $this->caminho($userId, $extensao, $rotulo, $agora);

        if (! Storage::disk('local')->put($path, $conteudo)) {
            $this->avisar('storage recusou a gravação', $userId);

            return null;
        }

        return [
            'path' => $path,
            'arquivado_em' => $agora->toIso8601String(),
        ];
    }

    public function expiraEm(string $url): ?int
    {
        if (! preg_match('#/infosimples-storage/[^/]+/(\d{10})/#', $url, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * Base segura pro nome do arquivo: só letras/números/espaço/ponto/parênteses/hífen.
     * Underscore é removido de propósito — "__" fica reservado como separador do ULID.
     */
    private function sanitizarRotulo(?string $rotulo): string
    {
        $rotulo = trim((string) $rotulo);
        if ($rotulo === '') {
            return '';
        }

        $rotulo = preg_replace('/[^\pL\pN .()-]+/u', ' ', $rotulo) ?: '';
        $rotulo = trim(preg_replace('/\s+/u', ' ', $rotulo) ?: '', '. ');
        // ".." é bloqueado pelos guards de path (pathPermitido) — colapsa qualquer run de pontos.
        $rotulo = preg_replace('/\.{2,}/', '.', $rotulo) ?: '';

        return Str::limit($rotulo, 120, '');
    }

    private function extensao(string $contentType, string $url): string
    {
        $tipo = strtolower(trim(explode(';', $contentType)[0] ?? ''));
        $porTipo = match ($tipo) {
            'application/pdf' => 'pdf',
            'text/html', 'application/xhtml+xml' => 'html',
            'application/xml', 'text/xml' => 'xml',
            default => null,
        };

        if ($porTipo !== null) {
            return $porTipo;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        $sufixo = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        return preg_match('/^[a-z0-9]{1,8}$/', $sufixo) ? $sufixo : 'bin';
    }

    /** @param array<string, mixed> $contexto */
    /** Motivo com o teto REAL aplicado — logar "10 MB" onde o teto era 64 mandava o plantão pro lugar errado. */
    private function motivoExcesso(int $maximo): string
    {
        return 'arquivo excede o limite de '.(int) round($maximo / (1024 * 1024)).' MB';
    }

    private function avisar(string $motivo, int $userId, array $contexto = []): void
    {
        Log::warning('Não foi possível arquivar comprovante de consulta.', array_merge([
            'motivo' => $motivo,
            'user_id' => $userId,
        ], $contexto));
    }
}
