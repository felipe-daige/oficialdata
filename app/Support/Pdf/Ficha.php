<?php

namespace App\Support\Pdf;

use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Investigacao\CreditoEstudio;
use App\Services\Investigacao\DividaEstudio;
use App\Support\Dinheiro;
use App\Support\Documento as Identificador;
use App\Support\HoraBr;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\TelefoneBr;
use App\Support\TextoOficial;
use App\Support\Uf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Ficha da Pessoa e da Empresa do Estúdio. Lê o mesmo perfil e o mesmo histórico da tela, faz o
 * resumo e o cruzamento, e anexa os comprovantes já arquivados. Não consulta nada.
 */
final class Ficha
{
    /** Cada comprovante é contado e juntado na requisição. Acima disto, a ficha avisa o recorte. */
    private const ANEXOS_MAX = 30;

    /** Linhas por lista. O resto fica na plataforma, com o aviso de recorte. */
    public const LINHAS_MAX = 60;

    /** Registros lidos por fonte para a linha do tempo. A contagem do resumo usa a resposta inteira. */
    private const EVENTOS_MAX = 5000;

    /** Na ordem da ficha do Estúdio: ícone, título da pessoa e título da empresa. */
    public const ASSUNTOS = [
        'onde' => ['alfinete', 'Contatos', 'Contatos'],
        'familia' => ['pessoas', 'Família', 'Sócios'],
        'empresas' => ['predio', 'Empresas', 'Participações'],
        'imoveis' => ['casa', 'Imóveis', 'Imóveis'],
        'veiculos' => ['carro', 'Veículos', 'Veículos'],
        'credito' => ['cartao', 'Crédito e Renda', 'Crédito'],
        'dividas' => ['dinheiro', 'Dívidas', 'Dívidas'],
        'protestos' => ['documento', 'Protestos', 'Protestos'],
        'certidoes' => ['certificado', 'Certidões', 'Certidões'],
        'processos' => ['balanca', 'Processos', 'Processos'],
        'sancoes' => ['escudo', 'Sanções', 'Sanções'],
        'politico' => ['perfil', 'Cargo Público', 'Cargo Público'],
    ];

    private const PAIS = ['mae_informada' => 'Mãe', 'pai_informado' => 'Pai'];

    private const TERMOS = [
        'Certidão Positiva' => 'aponta pendência. Negativa é limpa.',
        'Dívida Ajuizada' => 'já cobrada na Justiça.',
        'Penhora' => 'bem preso a uma dívida.',
        'Protesto' => 'dívida registrada em cartório.',
        'Sem Emissão' => 'a fonte não emitiu a certidão. Não indica débito.',
        'Comercial' => 'base de mercado, sem comprovante.',
    ];

    /** @param array{rede: array, pessoas?: array} $perfil  O mesmo de AcervoInvestigativo::perfil */
    public function gerar(int $conta, object $pessoa, array $perfil, array $dados, ?CarbonImmutable $emitidoEm = null): string
    {
        $temporarios = [];
        try {
            [$f, $paginas, $anexos] = $this->montar($conta, $pessoa, $perfil, $dados, $temporarios);

            return Documento::render('pdf.ficha.index', [
                'paginas' => $paginas,
                'estilos' => 'pdf.ficha._estilos',
                'titulo' => $f['pj'] ? 'Ficha da Empresa' : 'Ficha da Pessoa',
                'numero' => $f['numero'],
                'lembrete' => $f['lembrete'],
                'emitidoEm' => $emitidoEm ?? CarbonImmutable::now(HoraBr::FUSO),
                'f' => $f,
            ], anexos: $anexos);
        } finally {
            foreach ($temporarios as [$entregue, $original]) {
                DocumentoSemRequerente::descartar($entregue, $original);
            }
        }
    }

    /** @return array{0: array, 1: list<array>, 2: list<string>} */
    public function montar(int $conta, object $pessoa, array $perfil, array $dados, array &$temporarios = []): array
    {
        $documento = Identificador::normalizar($pessoa->documento);
        $pj = Identificador::ehCnpj($documento);
        $rede = $perfil['rede'] ?? ['raiz' => '', 'nos' => [], 'arestas' => []];
        $raiz = collect($rede['nos'] ?? [])->firstWhere('id', $rede['raiz'] ?? '') ?? [];
        $grupos = self::grupos($rede);
        $fontes = self::fontes((array) ($dados['historico'] ?? []), $pj, $conta);

        $nome = TextoOficial::nomeEntidade((string) ($pessoa->nome ?: ($dados['resumo']['nome'] ?? '') ?: ($raiz['rotulo'] ?? '')), $documento)
            ?: ($pj ? 'Empresa' : 'Pessoa');
        $identificador = ($pj ? 'CNPJ ' : 'CPF ').Identificador::formatar($documento);

        $contatos = self::contatos($grupos, $pj);
        $familia = $pj ? [] : self::familia($grupos['familia']);
        $empresas = self::empresas($grupos['empresas'], $perfil['pessoas'] ?? [], $pj);
        $veiculos = self::veiculos($grupos['veiculos']);
        $imoveis = self::imoveis($grupos['imoveis'], $fontes['imoveis'] ?? []);
        $processos = self::processos($grupos['processos'], $fontes['processos'] ?? []);
        $assuntos = $this->assuntos($pj, $fontes, $contatos, $familia, $empresas, $veiculos, $imoveis, $processos, $dados);
        $creditoReunido = $dados['credito_reunido'] ?? null;
        $dividas = self::dividas($fontes, $creditoReunido !== null);
        $evolucao = $dividas || $creditoReunido ? self::evolucaoDividas($fontes, $grupos['imoveis']) : [];
        foreach (array_keys($dividas) as $chave) {
            $assuntos[$chave]['interna'] = 'dividas';
        }
        if ($creditoReunido) {
            $incompleta = $creditoReunido['parcial'] || ($creditoReunido['consulta_protestos']['respondeu'] ?? true) === false
                || collect($creditoReunido['bases'])->contains(fn ($b) => $b['consultada'] && ! $b['respondeu']);
            $assuntos['credito'] = [
                'consultado' => true, 'comercial' => true, 'interna' => 'dividas',
                'fato' => $creditoReunido['total'] > 0 ? Dinheiro::brl($creditoReunido['total'])
                    : ($creditoReunido['nada'] ? 'Nada Consta' : ($incompleta ? 'Resultado Incompleto' : 'Valor Não Informado')),
                'selo' => $incompleta ? 'Resultado Incompleto' : ($creditoReunido['nada'] ? 'Nada Consta' : 'Consta'),
                'tom' => $creditoReunido['nada'] && ! $incompleta ? 'ok' : 'alerta',
            ] + $assuntos['credito'];
        } elseif (isset($dividas['credito'])) {
            // Base privada pesa como alerta, abaixo do que é registro público.
            $assuntos['credito'] = ['fato' => $dividas['credito']['destaque'], 'selo' => 'Consta', 'tom' => 'alerta'] + $assuntos['credito'];
            $assuntos['credito']['detalhe'] = filled($dados['renda'] ?? null) ? 'Renda Presumida de '.$dados['renda'].' por Mês' : '';
        }
        $vazia = ! array_filter($fontes) && ! array_filter($contatos) && ! $familia && ! $empresas['lista'] && ! $veiculos && ! $imoveis['lista'];

        // Os anexos seguem a ordem das Fontes Consultadas. Só o que a conta arquivou em PDF entra.
        $lista = $this->listaFontes($fontes, $pj);
        $anexos = [];
        $offset = 0;
        $recorteAnexos = 0;
        foreach ($lista as &$linha) {
            if ($linha['comercial'] || ! $linha['anexo']) {
                continue;
            }
            if (count($anexos) >= self::ANEXOS_MAX) {
                $recorteAnexos++;
                $linha['anexo'] = null;

                continue;
            }
            $entregue = $linha['anexo'];
            if (DocumentoSemRequerente::aceitaFonte($linha['chave'])) {
                // Cartório sai sempre sem o requerente. Sem a cópia, o documento fica de fora.
                $entregue = app(DocumentoSemRequerente::class)->paraEntrega($linha['anexo'], $linha['chave']);
                if ($entregue !== null) {
                    $temporarios[] = [$entregue, $linha['anexo']];
                }
            }
            $paginasAnexo = $entregue ? AnexosPdf::paginas($entregue) : null;
            if (! $paginasAnexo) {
                $linha['anexo'] = null;

                continue;
            }
            $linha['offset'] = $offset;
            $offset += $paginasAnexo;
            $anexos[] = $entregue;
        }
        unset($linha);
        $paginaAnexo = $origens = [];
        foreach ($lista as $linha) {
            foreach ($linha['chaves'] as $chave) {
                if (isset($linha['offset'])) {
                    $paginaAnexo[$chave] = $linha['offset'];
                }
                $origens[$chave] = $linha['comercial'] ? 'Base Comercial' : $linha['nome'].', '.$linha['orgao'];
            }
        }
        foreach ($assuntos as &$assunto) {
            $assunto['anexo'] = $assunto['fonte'] !== null ? ($paginaAnexo[$assunto['fonte']] ?? null) : null;
            $assunto['origem'] = $assunto['fonte'] !== null ? ($origens[$assunto['fonte']] ?? null) : null;
        }
        unset($assunto);

        $tempo = self::linhaDoTempo($pj, $contatos, $empresas, $imoveis, $processos, $fontes);
        $mapas = self::mapas($contatos, $imoveis, $processos);
        $sha = hash('sha256', json_encode([
            $documento, $nome, array_map(fn ($a) => [$a['fato'], $a['detalhe'], $a['selo']], $assuntos),
            array_map(fn ($l) => [$l['chaves'], $l['data'], $l['selo'], $l['resultados']], $lista),
            ...($dividas ? [$dividas] : []),
            ...($creditoReunido ? [$creditoReunido] : []),
            ...(array_filter($evolucao) ? [$evolucao] : []),
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        $hash = PdfReport::hashDocumento($conta, 'ficha', $documento, $sha);
        $lembrete = ($pj ? 'Empresa: ' : 'Pessoa: ').$nome.', '.$identificador;
        if (mb_strlen($lembrete) > 100) {
            $lembrete = ($pj ? 'Empresa: ' : 'Pessoa: ').$identificador;
        }

        $partes = $vazia ? ['resumo', 'fontes'] : ($pj ? ['resumo', 'patrimonio', 'socios', 'tempo', 'fontes'] : ['resumo', 'patrimonio', 'tempo', 'fontes']);
        if ($dividas || $creditoReunido) {
            array_splice($partes, 1, 0, ['dividas']);
        }
        $f = [
            'pj' => $pj, 'vazia' => $vazia, 'nome' => $nome, 'identificador' => $identificador,
            'numero' => 'OD-'.implode('-', str_split($hash, 4)), 'hash' => $hash, 'sha256' => $sha,
            'lembrete' => $lembrete, 'partes' => $partes,
            'identidade' => self::identidade($pj, $raiz, $dados),
            'assuntos' => $assuntos,
            'contagem' => self::contagem($assuntos),
            'conclusao' => $vazia ? [] : self::conclusao($pj, $assuntos, $contatos),
            'atencao' => self::atencao($assuntos),
            'termos' => self::termos($assuntos, $lista),
            'faltam' => array_values(array_map(fn ($a) => $a['titulo'], array_filter($assuntos, fn ($a) => ! $a['consultado']))),
            'dividas' => $dividas, 'credito_reunido' => $creditoReunido, 'evolucao' => $evolucao,
            'patrimonio' => self::patrimonio($pj, $imoveis, $veiculos, $empresas),
            'contatos' => $contatos, 'familia' => $familia, 'empresas' => $empresas, 'veiculos' => $veiculos,
            'tempo' => $tempo, 'mapas' => $mapas,
            'fontes' => $lista, 'recorteAnexos' => $recorteAnexos, 'totalAnexos' => count($anexos),
        ];

        return [$f, array_map(fn ($parte) => ['fluxo' => true, 'parte' => $parte], $partes), $anexos];
    }

    /** O mesmo agrupamento da ficha do Estúdio (`estudio-perfil.js`), um nó por item. */
    public static function grupos(array $rede): array
    {
        $raiz = $rede['raiz'] ?? '';
        $nos = array_column($rede['nos'] ?? [], null, 'id');
        $grupos = array_fill_keys(['localizacao', 'telefone', 'email', 'familia', 'empresas', 'imoveis', 'veiculos', 'processos', 'outros'], []);
        foreach ($rede['arestas'] ?? [] as $a) {
            if (($a['de'] ?? null) !== $raiz && ($a['para'] ?? null) !== $raiz) {
                continue;
            }
            $n = $nos[$a['de'] === $raiz ? $a['para'] : $a['de']] ?? null;
            if (! $n || $n['id'] === $raiz) {
                continue;
            }
            $vinculo = (string) ($a['vinculo'] ?? '');
            $tipoBem = (string) ($n['bem']['tipo'] ?? '');
            $grupo = match (true) {
                ($n['estado'] ?? '') === 'bem' => str_starts_with($tipoBem, 'imovel') ? 'imoveis' : ($tipoBem === 'veiculo' ? 'veiculos' : 'outros'),
                ($n['estado'] ?? '') === 'processo' => 'processos',
                in_array($n['tipo_informacao'] ?? '', ['localizacao', 'telefone', 'email'], true) => $n['tipo_informacao'],
                isset(self::PAIS[$vinculo]) || preg_match('/parente|familiar/', $vinculo) === 1 => 'familia',
                ($n['tipo_pessoa'] ?? '') === 'PJ' || preg_match('/socio|societ|administrador/', $vinculo) === 1 => 'empresas',
                default => 'outros',
            };
            $grupos[$grupo][$n['id']] ??= ['no' => $n, 'arestas' => []];
            $grupos[$grupo][$n['id']]['arestas'][] = $a;
        }

        return array_map('array_values', $grupos);
    }

    /** Assunto do resumo a que a fonte pertence. Cadastro e situação do CPF ficam só na identificação. */
    public static function assuntoDa(string $chave, bool $pj): ?string
    {
        return match (true) {
            $chave === 'cadastro' => $pj ? 'familia' : 'empresas',
            in_array($chave, ['cadastro_pf', 'analise_fiscal'], true) || str_starts_with($chave, 'obito') => null,
            ResultadoFonte::veicular($chave) => 'veiculos',
            str_contains($chave, 'protesto') => 'protestos',
            DividaEstudio::ehFonte($chave) || $chave === 'cadin_nacional' || str_starts_with($chave, 'divida_ativa') => 'dividas',
            preg_match('/^(cnd|crf|certidao|mte_certidao)/', $chave) === 1 => 'certidoes',
            str_starts_with($chave, 'pep_') => 'politico',
            preg_match('/^(ceis|cnep|cepim|improbidade|tcu|leniencia|ceaf|tce_|ofac|onu_|ue_|uk_|icij|sit_trabalho_escravo|trabalho_escravo|ibama|cgu)/', $chave) === 1 => 'sancoes',
            ResultadoFonte::processual($chave, []) => 'processos',
            preg_match('/^(pesquisa_previa|registradores|sigef|car_|cib|spu|iptu|matricula|onr)/', $chave) === 1 => 'imoveis',
            in_array($chave, ['participacao_societaria', 'vinculos_societarios'], true) => 'empresas',
            $chave === 'quod_restritivo_acoes' || CreditoEstudio::ehFonte($chave) || preg_match('/^(credito|renda|score|bcb_valores)/', $chave) === 1 => 'credito',
            OrigemComprovante::comercial($chave) => 'onde',
            default => null,
        };
    }

    private static function fontes(array $historico, bool $pj, int $conta): array
    {
        $porAssunto = [];
        foreach (self::escolherRespostas($historico) as $chave => $h) {
            $consultado = ($h['estado'] ?? null) === 'Consultado';
            $fonteDivida = $consultado && DividaEstudio::ehFonte($chave);
            if ($fonteDivida) {
                $original = (array) ($h['bloco'] ?? []);
                if (! array_key_exists('divida', $h)) {
                    $h['divida'] = DividaEstudio::ler($chave, $original);
                }
                $h['bloco'] = $h['divida'] === null
                    ? ['status_consulta' => 'INDETERMINADO'] + $original
                    : ['status' => $h['divida']['nada'] ? 'Negativa' : 'Positiva'] + $original
                        + ['total_registros' => $h['divida']['total'], 'registros' => $original['protestos'] ?? []];
            }
            if (! $r = self::resultadoDaFonte($chave, $h)) {
                continue;
            }
            unset($r['frase']);
            $r['linhas'] = array_column($r['linhas'], 'valor', 'rotulo');
            if ($fonteDivida) {
                unset($r['linhas']['Valor Somado']);
                if (($valor = $h['divida']['valor'] ?? null) !== null) {
                    $r['linhas']['Valor Somado'] = TextoComprovante::reais($valor);
                }
                $r['bloco'] = $original;
            }
            $porAssunto[self::assuntoDa($chave, $pj) ?? 'outras'][$chave] = $r + [
                'chave' => $chave, 'data' => substr((string) ($h['consultado_em'] ?? ''), 0, 10), 'consultado' => $consultado,
                'resultado_id' => $h['resultado_id'] ?? null, 'total' => self::total($r['bloco']),
                'anexo' => $r['comercial'] ? null : self::anexo($r['bloco'], $conta),
            ] + array_intersect_key($h, ['divida' => true, 'credito' => true]);
        }

        return $porAssunto;
    }

    /**
     * Uma linha de histórico por fonte, a mais recente primeiro: a última resposta concluída vence;
     * sem ela, a última tentativa. O PDF da ficha e a gaveta do Estúdio escolhem por aqui.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function escolherRespostas(array $historico): array
    {
        $escolhidas = [];
        foreach ($historico as $h) {
            $chave = $h['chave'] ?? null;
            if (! is_string($chave)) {
                continue;
            }
            if (! isset($escolhidas[$chave]) || ($escolhidas[$chave]['estado'] !== 'Consultado' && ($h['estado'] ?? '') === 'Consultado')) {
                $escolhidas[$chave] = $h;
            }
        }

        return $escolhidas;
    }

    /**
     * Leitura de uma fonte, a partir da linha de histórico do `FichaPessoa`. O PDF da ficha e a gaveta
     * do Estúdio passam por aqui. `null` quando não há nada a mostrar.
     *
     * @return array{estado:string, tom:string, fato:string, frase:string, linhas:list<array{icone:string, rotulo:string, valor:string}>,
     *     comercial:bool, nome:string, orgao:?string, logo:?string, bloco:array}|null
     */
    public static function resultadoDaFonte(string $chave, array $historico): ?array
    {
        $bloco = (array) ($historico['bloco'] ?? []);
        $estado = $historico['estado'] ?? '';
        if ($bloco === [] && $estado === 'Sem informação') {
            return null;
        }
        $bloco = match ($estado) {
            'Consulta em andamento' => ['status_consulta' => 'EM_ANDAMENTO'] + $bloco,
            'Consulta indisponível' => strtoupper((string) ($bloco['status_consulta'] ?? '')) === 'INDETERMINADO'
                ? $bloco : ['status_consulta' => 'INDISPONIVEL'] + $bloco,
            default => $bloco,
        };
        $comercial = OrigemComprovante::comercial($chave, $bloco);
        if ($bloco === []) {
            $r = ['estado' => 'Não Encontrado', 'tom' => 'neutro', 'fato' => 'Sem Informação', 'frase' => '', 'linhas' => []];
        } else {
            $rf = ResultadoFonte::de($chave, $bloco);
            $r = ['estado' => $rf->estado, 'tom' => $rf->tom, 'fato' => $rf->fato, 'frase' => $rf->frase, 'linhas' => $rf->linhas];
        }
        $origem = OrigemComprovante::identificar($chave, $comercial);

        return $r + ['comercial' => $comercial, 'nome' => $origem['nome'], 'orgao' => $origem['orgao'],
            'logo' => $origem['logo'], 'bloco' => $bloco];
    }

    private static function anexo(array $bloco, int $conta): ?string
    {
        if (! empty($bloco['comprovante_excluido_em'])) {
            return null;
        }
        // A cópia com a abertura do comprovante vem primeiro; o original do órgão, na falta dela.
        foreach (['comprovante_consulta_arquivo', 'comprovante_arquivo'] as $campo) {
            $caminho = AnexosPdf::caminho(is_string($bloco[$campo] ?? null) ? $bloco[$campo] : null, $conta);
            if ($caminho) {
                return $caminho;
            }
        }

        return null;
    }

    private static function total(array $bloco): int
    {
        $itens = $bloco['registros'] ?? $bloco['imoveis'] ?? $bloco['processos'] ?? $bloco['veiculos']
            ?? array_merge((array) ($bloco['participacoes'] ?? []), (array) ($bloco['encerradas'] ?? []));

        return max(count(array_filter((array) $itens, 'is_array')), (int) ($bloco['total_registros'] ?? 0));
    }

    private static function itens(array $bloco): array
    {
        return array_slice(array_values(array_filter((array) ($bloco['registros'] ?? $bloco['processos'] ?? $bloco['imoveis'] ?? []), 'is_array')), 0, self::EVENTOS_MAX);
    }

    private static function ano(mixed $valor): ?int
    {
        return preg_match('/\b(19[5-9]\d|20\d{2})\b/', (string) $valor, $m) ? (int) $m[1] : null;
    }

    /** Primeiro e último ano em que as fontes viram o vínculo. `ate` ausente com `desde` = vigente. */
    private static function periodo(array $arestas, bool $vigente): array
    {
        $anos = [];
        $fim = null;
        foreach ($arestas as $a) {
            foreach (['desde', 'visto_em'] as $campo) {
                if ($ano = self::ano($a[$campo] ?? null)) {
                    $anos[] = $ano;
                }
            }
            if ($ano = self::ano($a['ate'] ?? null)) {
                $fim = max($fim ?? 0, $ano);
            }
        }
        if (! $anos) {
            return [null, $fim];
        }

        return [min($anos), $fim ?? ($vigente && self::ano($arestas[0]['desde'] ?? null) ? (int) date('Y') : max($anos))];
    }

    private static function fonteComercial(array $arestas): bool
    {
        foreach ($arestas as $a) {
            foreach (array_merge([$a['fonte'] ?? $a['origem'] ?? null], (array) ($a['fontes'] ?? [])) as $fonte) {
                if (is_string($fonte) && OrigemComprovante::comercial($fonte)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function contatos(array $grupos, bool $pj): array
    {
        $contatos = ['localizacao' => [], 'telefone' => [], 'email' => []];
        foreach ($contatos as $tipo => $_) {
            $itens = [];
            foreach ($grupos[$tipo] as $item) {
                $n = $item['no'];
                $valor = trim((string) ($n['sub'] ?? $n['rotulo'] ?? ''));
                $id = match ($tipo) {
                    'telefone' => TelefoneBr::canonico($valor) ?: $valor,
                    'email' => mb_strtolower($valor),
                    default => Str::lower(Str::ascii(Str::squish($valor))),
                };
                if ($id === '') {
                    continue;
                }
                $itens[$id] ??= ['no' => $n, 'arestas' => []];
                array_push($itens[$id]['arestas'], ...$item['arestas']);
            }
            foreach ($itens as $item) {
                $n = $item['no'];
                [$inicio, $fim] = self::periodo($item['arestas'], false);
                $comercial = self::fonteComercial($item['arestas']);
                $valor = trim((string) ($n['sub'] ?? $n['rotulo'] ?? ''));
                $contato = ['inicio' => $inicio, 'fim' => $fim, 'comercial' => $comercial,
                    'origem' => $comercial ? 'Base Comercial' : 'Receita Federal'];
                if ($tipo === 'localizacao') {
                    $nome = static fn ($v) => TextoComprovante::nome(trim((string) $v));
                    $rua = trim(implode(', ', array_filter([$nome($n['logradouro'] ?? ''), trim((string) ($n['numero'] ?? '')), $nome($n['complemento'] ?? '')])));
                    $cep = preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', preg_replace('/\D/', '', (string) ($n['cep'] ?? '')));
                    $cidade = $nome($n['cidade'] ?? '');
                    $uf = Uf::valida($n['uf'] ?? null) ? Uf::normalizar($n['uf']) : '';
                    $contato += [
                        'linha' => $rua !== '' ? $rua : $nome(str_replace([' · ', ' — '], ', ', $valor)),
                        'local' => implode(', ', array_filter([$nome($n['bairro'] ?? ''), $cidade, $uf, $cep])),
                        'cidade' => $cidade, 'uf' => $uf,
                    ];
                } else {
                    $contato += [
                        'linha' => $tipo === 'telefone' ? TelefoneBr::formatar($valor) : mb_strtolower($valor),
                        'tipo' => $tipo === 'email' ? 'E-mail' : (TelefoneBr::ehCelular($valor) ? 'Celular' : 'Fixo'),
                    ];
                }
                $contatos[$tipo][] = $contato;
            }
            // Mais recente primeiro; sem data, na ordem das fontes.
            usort($contatos[$tipo], fn ($a, $b) => ($b['fim'] ?? 0) <=> ($a['fim'] ?? 0));
        }

        return $contatos;
    }

    private static function familia(array $itens): array
    {
        $familia = [];
        foreach ($itens as $item) {
            $n = $item['no'];
            $a = $item['arestas'][0];
            $papel = self::PAIS[$a['vinculo'] ?? ''] ?? (filled($a['rotulo'] ?? null) && ! preg_match('/^(parente|v[ií]nculo)/iu', $a['rotulo']) ? $a['rotulo'] : null)
                ?? (filled($n['sub'] ?? null) && ! preg_match('/\d/', $n['sub']) ? $n['sub'] : 'Parente');
            $idade = is_numeric($n['meta']['idade'] ?? null) ? (int) $n['meta']['idade'] : null;
            $documento = Identificador::ehCpf($n['documento'] ?? '') ? 'CPF '.Identificador::formatar($n['documento']) : null;
            $familia[] = [
                'nome' => TextoOficial::nomeEntidade($n['rotulo'] ?? null, $n['documento'] ?? $n['tipo_pessoa'] ?? $n['id']),
                'papel' => TextoComprovante::nome(str_replace('(o)', '', (string) $papel)),
                'detalhe' => $idade ? $idade.' Anos' : $documento,
                'comercial' => self::fonteComercial($item['arestas']),
            ];
        }

        return $familia;
    }

    /** Pessoa: empresas em que é sócia. Empresa: sócios (pessoas) e participações (empresas). */
    private static function empresas(array $itens, array $pessoas, bool $pj): array
    {
        $empresas = $socios = [];
        $capital = 0;
        foreach ($itens as $item) {
            $n = $item['no'];
            $a = $item['arestas'][0];
            [$inicio, $fim] = self::periodo($item['arestas'], true);
            $papel = TextoComprovante::nome((string) ($a['rotulo_extra'] ?? $a['rotulo'] ?? ''));
            $inicio ??= self::ano($n['meta']['data_entrada'] ?? null);
            if (($n['tipo_pessoa'] ?? '') === 'PJ') {
                $situacao = TextoComprovante::nome(mb_strtoupper((string) ($n['meta']['situacao_cadastral'] ?? '')));
                $centavos = TextoComprovante::centavos($n['meta']['capital_social'] ?? null);
                $capital += $centavos ?? 0;
                $empresas[] = [
                    'documento' => Identificador::formatar($n['documento'] ?? '') ?? '',
                    'nome' => TextoOficial::nomeEntidade($n['rotulo'] ?? null, $n['documento'] ?? $n['tipo_pessoa'] ?? $n['id']),
                    'papel' => $papel ?: 'Sócio', 'situacao' => $situacao, 'inicio' => $inicio, 'fim' => $fim,
                    'tom' => match (Str::slug($situacao)) {
                        'ativa' => 'info',
                        'baixada', '' => 'neutro',
                        default => 'restricao',
                    },
                    'comercial' => self::fonteComercial($item['arestas']),
                ];
            } elseif ($pj) {
                $documento = Identificador::ehCpf($n['documento'] ?? '') ? Identificador::formatar($n['documento']) : ($n['mascara'] ?? null);
                $socios[] = [
                    'nome' => TextoOficial::nomeEntidade($n['rotulo'] ?? null, $n['documento'] ?? $n['tipo_pessoa'] ?? $n['id']),
                    'documento' => $documento ? 'CPF '.$documento : '',
                    'papel' => $papel ?: 'Sócio', 'inicio' => $inicio, 'fim' => $fim,
                    'ficha' => isset($pessoas[$n['id']]),
                ];
            }
        }
        usort($empresas, fn ($a, $b) => ($a['tom'] === 'info' ? 0 : 1) <=> ($b['tom'] === 'info' ? 0 : 1));

        return [
            'lista' => $empresas, 'total' => count($empresas),
            'ativas' => count(array_filter($empresas, fn ($e) => $e['tom'] === 'info')),
            'capital' => $capital ? TextoComprovante::reais($capital / 100) : null,
            'socios' => $socios, 'totalSocios' => count($socios),
        ];
    }

    private static function veiculos(array $itens): array
    {
        $veiculos = [];
        foreach ($itens as $item) {
            $n = $item['no'];
            $detalhes = (array) ($n['bem']['detalhes'] ?? []);
            $restricoes = ResultadoFonte::restricoes($detalhes);
            $veiculos[] = [
                'placa' => (string) ($n['bem']['placa'] ?? $n['rotulo'] ?? ''),
                'modelo' => TextoComprovante::nome(trim(str_replace([' · ', ' — '], ', ', (string) ($detalhes['marca_modelo'] ?? $n['sub'] ?? '')))),
                'ano' => trim(implode('/', array_unique(array_filter([$detalhes['ano_fabricacao'] ?? null, $detalhes['ano_modelo'] ?? $detalhes['ano'] ?? null])))),
                'fipe' => TextoComprovante::reais($detalhes['valor_fipe'] ?? $detalhes['fipe'] ?? null),
                'restricoes' => $restricoes === '' ? [] : array_map('trim', explode(',', $restricoes)),
            ];
        }
        // Com restrição primeiro, como na lista do comprovante.
        usort($veiculos, fn ($a, $b) => ($b['restricoes'] ? 1 : 0) <=> ($a['restricoes'] ? 1 : 0));

        return $veiculos;
    }

    private static function imoveis(array $itens, array $fontes): array
    {
        $lista = [];
        foreach ($itens as $item) {
            $bem = (array) ($item['no']['bem'] ?? []);
            $onus = mb_strtolower(implode(' ', array_map('strval', array_filter([
                ...(array) ($bem['detalhes']['onus'] ?? []), $bem['detalhes']['restricoes'] ?? null, $bem['detalhes']['situacao'] ?? null,
            ], 'is_scalar'))));
            [$inicio] = self::periodo($item['arestas'], false);
            $lista[] = ['uf' => Uf::valida($bem['uf'] ?? null) ? Uf::normalizar($bem['uf']) : '',
                'penhora' => (bool) preg_match('/penhor|arrest|indispon|sequestr/u', $onus), 'inicio' => $inicio];
        }
        // Sem bem no quadro, a Pesquisa Prévia ainda diz quantos e onde.
        $pesquisa = $fontes['pesquisa_previa_bens'] ?? null;
        $total = max(count($lista), $pesquisa['total'] ?? 0);
        $ufs = array_count_values(array_filter(array_column($lista, 'uf')));
        if (! $ufs && $pesquisa) {
            foreach (self::itens($pesquisa['bloco']) as $r) {
                if (Uf::valida($r['uf'] ?? null)) {
                    $uf = Uf::normalizar($r['uf']);
                    $ufs[$uf] = ($ufs[$uf] ?? 0) + 1;
                }
            }
        }
        arsort($ufs);

        return ['lista' => $lista, 'total' => $total, 'ufs' => $ufs, 'penhoras' => count(array_filter(array_column($lista, 'penhora')))];
    }

    private static function processos(array $itens, array $fontes): array
    {
        $total = $ativos = $reu = 0;
        $ufs = [];
        $anos = [];
        $homonimos = 0;
        foreach ($fontes as $fonte) {
            $total += $fonte['total'];
            $ativos += (int) str_replace('.', '', (string) ($fonte['linhas']['Ativos'] ?? 0));
            $reu += (int) str_replace('.', '', (string) ($fonte['linhas']['Como Parte Ré'] ?? 0));
            if (preg_match('/^(?:pdpj_processos_|certidao_)?tj([a-z]{2})/', $fonte['chave'], $m) && Uf::valida($m[1]) && $fonte['total']) {
                $uf = Uf::normalizar($m[1]);
                $ufs[$uf] = ($ufs[$uf] ?? 0) + $fonte['total'];
            }
            foreach (self::itens($fonte['bloco']) as $r) {
                $homonimos += empty($r['possivel_homonimo']) ? 0 : 1;
                if ($ano = self::ano($r['distribuicao'] ?? $r['data_distribuicao'] ?? $r['data'] ?? null)) {
                    $anos[$ano] ??= ['total' => 0, 'ativo' => false];
                    $anos[$ano]['total']++;
                    $anos[$ano]['ativo'] = $anos[$ano]['ativo'] || ResultadoFonte::ativo($r);
                }
            }
        }
        if (! $ufs) {
            foreach ($itens as $item) {
                if (preg_match('/^TJ([A-Z]{2})$/', (string) ($item['no']['meta']['Tribunal'] ?? ''), $m) && Uf::valida($m[1])) {
                    $ufs[$m[1]] = ($ufs[$m[1]] ?? 0) + 1;
                }
            }
        }
        arsort($ufs);

        return ['total' => max($total, count($itens)), 'ativos' => $ativos, 'reu' => $reu, 'ufs' => $ufs, 'anos' => $anos, 'homonimos' => $homonimos];
    }

    private function assuntos(bool $pj, array $fontes, array $contatos, array $familia, array $empresas, array $veiculos, array $imoveis, array $processos, array $dados): array
    {
        $assuntos = [];
        foreach (self::ASSUNTOS as $chave => [$icone, $tituloPf, $tituloPj]) {
            $deste = $fontes[$chave] ?? [];
            // Cargo público só aparece quando foi consultado: não é um assunto que "falta" na ficha.
            if ($chave === 'politico' && ! $deste) {
                continue;
            }
            // A mais grave primeiro: é a que dá o fato e a página do comprovante.
            uasort($deste, fn ($a, $b) => self::peso($b['tom']) <=> self::peso($a['tom']));
            $principal = $deste ? reset($deste) : null;
            $a = ['chave' => $chave, 'icone' => $icone, 'titulo' => $pj ? $tituloPj : $tituloPf, 'fato' => '', 'detalhe' => '',
                'selo' => null, 'tom' => null, 'interna' => null, 'fonte' => $principal['chave'] ?? null,
                'comercial' => $principal['comercial'] ?? false, 'consultado' => (bool) $deste];
            $a = match ($chave) {
                'onde' => self::onde($a, $pj, $contatos),
                'familia' => $pj ? self::socios($a, $empresas) : self::parentes($a, $familia),
                'empresas' => self::sociedades($a, $pj, $empresas),
                'imoveis' => self::bens($a, $imoveis),
                'veiculos' => self::carros($a, $veiculos, $pj),
                'credito' => self::credito($a, $deste, $dados),
                'processos' => self::acoes($a, $processos, $deste),
                default => self::porFontes($a, $deste),
            };
            $assuntos[$chave] = $a;
        }

        return $assuntos;
    }

    private static function peso(?string $tom): int
    {
        return match ($tom) {
            'restricao' => 5, 'alerta' => 4, 'info' => 3, 'ok' => 2, 'neutro' => 1, default => 0,
        };
    }

    private static function lista(array $itens, int $limite = 2): string
    {
        $itens = array_values(array_unique(array_filter($itens)));
        if (count($itens) > $limite) {
            return implode(', ', array_slice($itens, 0, $limite)).' e Mais '.(count($itens) - $limite);
        }

        return count($itens) > 1 ? implode(', ', array_slice($itens, 0, -1)).' e '.end($itens) : ($itens[0] ?? '');
    }

    private static function plural(int $n, string $um, string $varios): string
    {
        return number_format($n, 0, ',', '.').' '.($n === 1 ? $um : $varios);
    }

    private static function onde(array $a, bool $pj, array $contatos): array
    {
        $enderecos = $contatos['localizacao'];
        $total = count($enderecos) + count($contatos['telefone']) + count($contatos['email']);
        if (! $total) {
            return $a;
        }
        $recente = $enderecos[0] ?? null;
        $a['fato'] = $recente && $recente['cidade'] ? $recente['cidade'].($recente['uf'] ? ', '.$recente['uf'] : '') : self::plural(count($contatos['telefone']), 'Telefone', 'Telefones');
        $a['detalhe'] = $enderecos ? self::plural(count($enderecos), 'Endereço', 'Endereços') : '';
        if ($pj && $recente) {
            $a['fato'] = 'Sede em '.$a['fato'];
        }
        $a['selo'] = 'Encontrado';
        $a['tom'] = 'info';
        $a['interna'] = 'patrimonio';
        $a['comercial'] = (bool) array_filter(array_merge(...array_values($contatos)), fn ($c) => $c['comercial']);
        $a['consultado'] = true;

        return $a;
    }

    private static function parentes(array $a, array $familia): array
    {
        if (! $familia) {
            return $a;
        }
        $a['fato'] = self::plural(count($familia), 'Parente', 'Parentes');
        $a['detalhe'] = self::lista(array_column($familia, 'papel'), 3);
        $a['interna'] = 'patrimonio';
        $a['comercial'] = (bool) array_filter(array_column($familia, 'comercial'));
        $a['consultado'] = true;

        return $a;
    }

    private static function socios(array $a, array $empresas): array
    {
        if (! $empresas['totalSocios']) {
            return $a;
        }
        $a['fato'] = self::plural($empresas['totalSocios'], 'Sócio', 'Sócios');
        $a['detalhe'] = self::lista(array_map(fn ($s) => preg_replace('/^(\S+)(?:\s.*\s|\s)(\S+)$/u', '$1 $2', $s['nome']), $empresas['socios']), 1);
        $a['interna'] = 'socios';
        $a['comercial'] = false;
        $a['consultado'] = true;

        return $a;
    }

    private static function sociedades(array $a, bool $pj, array $empresas): array
    {
        if (! $empresas['total']) {
            return $a['consultado'] ? ['fato' => 'Nenhuma Empresa', 'selo' => 'Não Encontrado', 'tom' => 'neutro'] + $a : $a;
        }
        $a['fato'] = $pj ? self::plural($empresas['total'], 'Participação', 'Participações') : self::plural($empresas['total'], 'Empresa', 'Empresas');
        $a['detalhe'] = self::lista(array_map(fn ($e) => Str::words(trim(preg_replace('/\b(Ltda|S\.?\/?A\.?|Me|Epp|Eireli)\b\.?/iu', '', $e['nome'])), 2, ''), $empresas['lista']), 1);
        if ($empresas['ativas']) {
            $a['selo'] = self::plural($empresas['ativas'], 'Ativa', 'Ativas');
            $a['tom'] = 'info';
        }
        $a['interna'] = 'patrimonio';
        $a['comercial'] = (bool) array_filter(array_column($empresas['lista'], 'comercial'));
        $a['consultado'] = true;

        return $a;
    }

    private static function bens(array $a, array $imoveis): array
    {
        if (! $imoveis['total']) {
            return $a['consultado'] ? ['fato' => 'Nenhum Imóvel', 'detalhe' => 'No Recorte Consultado', 'selo' => 'Não Encontrado', 'tom' => 'neutro'] + $a : $a;
        }
        $a['fato'] = self::plural($imoveis['total'], 'Imóvel', 'Imóveis');
        $a['detalhe'] = self::lista(array_keys($imoveis['ufs']), 3);
        [$a['selo'], $a['tom']] = $imoveis['penhoras'] ? ['Penhora em '.$imoveis['penhoras'], 'alerta'] : ['Encontrado', 'info'];
        $a['interna'] = $a['fonte'] ? null : 'patrimonio';
        $a['consultado'] = true;

        return $a;
    }

    private static function carros(array $a, array $veiculos, bool $pj): array
    {
        if (! $veiculos) {
            return $a['consultado'] ? ['fato' => 'Nenhum Veículo', 'selo' => 'Não Encontrado', 'tom' => 'neutro', 'comercial' => true] + $a : $a;
        }
        $fipe = array_sum(array_map(fn ($v) => TextoComprovante::centavos($v['fipe']) ?? 0, $veiculos));
        $restritos = count(array_filter(array_column($veiculos, 'restricoes')));
        $a['fato'] = self::plural(count($veiculos), 'Veículo', 'Veículos');
        $a['detalhe'] = $fipe ? 'FIPE '.TextoComprovante::reais($fipe / 100) : '';
        [$a['selo'], $a['tom']] = $restritos ? ['Restrição em '.$restritos, 'alerta'] : ['Sem Restrição', 'ok'];
        $a['interna'] = $pj ? 'socios' : 'patrimonio';
        $a['comercial'] = true;
        $a['consultado'] = true;
        $a['fonte'] = null;

        return $a;
    }

    private static function dividas(array $fontes, bool $creditoReunido): array
    {
        $blocos = [];
        foreach (['credito' => 'Crédito', 'protestos' => 'Protestos', 'dividas' => 'Dívida Ativa'] as $assunto => $rotulo) {
            if ($creditoReunido && in_array($assunto, ['credito', 'protestos'], true)) {
                continue;
            }
            $registros = $valores = $datas = [];
            $total = $cartorios = 0;
            $score = $destaque = null;
            $daFamilia = $fontes[$assunto] ?? [];
            if ($assunto === 'credito' && (isset($daFamilia['credito_score_pf']) || isset($daFamilia['credito_score_pj']))) {
                unset($daFamilia['serasa']);
            }
            foreach ($daFamilia as $chave => $fonte) {
                if (! $fonte['consultado']) {
                    continue;
                }
                if ($assunto === 'credito' && CreditoEstudio::ehFonte($chave)) {
                    $credito = $fonte['credito'] ?? CreditoEstudio::ler($fonte['bloco']);
                    $divida = $credito['negativacoes'];
                } elseif (DividaEstudio::ehFonte($chave)) {
                    $divida = $fonte['divida'];
                } else {
                    continue;
                }
                $quantidade = max($divida['total'] ?? 0, count($divida['registros'] ?? []));
                if ($quantidade === 0 || $divida['nada']) {
                    continue;
                }

                $total += $quantidade;
                array_push($registros, ...$divida['registros']);
                $valores[] = ['valor' => $divida['valor']
                    ?? ($assunto === 'credito' && $quantidade === count($divida['registros'])
                        ? DividaEstudio::somarValores($divida['registros']) : null)];
                if ($data = TextoComprovante::data($fonte['data'])) {
                    $datas[$data] = $data;
                }
                if ($assunto === 'credito') {
                    $score ??= $credito['score'];
                    $destaque ??= $credito['destaque'];
                } elseif ($assunto === 'protestos') {
                    $cartorios = count((array) ($fonte['bloco']['cartorios'] ?? []));
                }
            }
            if ($total === 0) {
                continue;
            }

            $linhas = $assunto === 'credito' ? CreditoEstudio::porCredor($registros) : DividaEstudio::porCredor($registros);
            $protestos = $assunto === 'protestos';
            $credores = max($cartorios, count(array_filter(array_column($linhas, 'credor'))));
            $contagem = self::plural($total, 'Registro', 'Registros')
                .($credores ? ' em '.self::plural($credores, $protestos ? 'Cartório' : 'Credor', $protestos ? 'Cartórios' : 'Credores') : '');
            $restantes = array_slice($linhas, 8);
            $blocos[$assunto] = compact('rotulo', 'contagem', 'datas', 'score', 'destaque', 'protestos') + [
                'valor' => $valor = DividaEstudio::somarValores($valores),
                'linhas' => array_slice($linhas, 0, 8),
                'base' => $valor ?? array_sum(array_column($linhas, 'valor')),
                'restantes' => count($restantes),
                'valorRestante' => DividaEstudio::somarValores($restantes),
            ];
        }

        return $blocos;
    }

    /**
     * Dívida ativa e protestos em aberto, somados mês a mês, e o que a dívida com a União muda.
     * Fora da soma: o que a fonte diz que foi pago e o protesto que pode repetir a dívida ativa.
     *
     * @return array{meses: array<string, float>, fora: int, efeitos: list<string>}
     */
    private static function evolucaoDividas(array $fontes, array $imoveis): array
    {
        $dito = fn ($v) => is_scalar($v) ? (string) $v : '';
        $abertas = [];
        foreach (['pgfn_devedores' => 'dividas', 'pge_sp_divida_ativa' => 'dividas', 'protestos' => 'protestos'] as $chave => $assunto) {
            $fonte = $fontes[$assunto][$chave] ?? null;
            if (! ($fonte['consultado'] ?? false) || ! ($fonte['divida'] ?? null) || $fonte['divida']['nada']) {
                continue;
            }
            $aberta = fn ($r) => is_array($r)
                && ! preg_match('/\b(pag[oa]|quitad|cancelad|extint)/iu', $dito($r['situacao'] ?? ''))
                && ! ($chave === 'protestos' && ! empty($abertas['pgfn_devedores'])
                    && preg_match('/fazenda nacional|pgfn/iu', $dito($r['credor'] ?? $r['cedente'] ?? $r['apresentante'] ?? '')));
            $bloco = $fonte['bloco'];
            $grupos = (array) ($bloco['registros'] ?? $bloco['protestos'] ?? []);
            $restantes = array_map(fn ($g) => isset($g['debitos']) ? ['debitos' => array_filter((array) $g['debitos'], $aberta)] + $g : $g, array_filter($grupos, $aberta));
            $restantes = array_filter($restantes, fn ($g) => ! isset($g['debitos']) || $g['debitos']);
            if ($grupos && ! $restantes) {
                continue;
            }
            // Sem a relação das dívidas, o total da fonte ainda diz que há dívida, só não diz quando.
            $abertas[$chave] = DividaEstudio::registros($chave, ['registros' => $restantes] + $bloco)
                ?: array_fill(0, max(1, $fonte['divida']['total']), ['valor' => null, 'desde' => null]);
        }

        $centavos = [];
        $fora = 0;
        foreach (array_merge(...array_values($abertas)) as $r) {
            if ($r['valor'] > 0 && preg_match('#(\d{2})/(\d{4})$#', (string) $r['desde'], $m)) {
                $centavos["$m[2]-$m[1]"] = ($centavos["$m[2]-$m[1]"] ?? 0) + (int) round($r['valor'] * 100);
            } else {
                $fora++;
            }
        }
        ksort($centavos);
        $soma = 0;
        $meses = array_map(function (int $valor) use (&$soma) {
            return ($soma += $valor) / 100;
        }, $centavos);

        $efeitos = [];
        if (! empty($abertas['pgfn_devedores'])) {
            $efeitos[] = 'A CND Federal pode sair positiva enquanto a dívida com a União estiver aberta.';
            // Só o que a matrícula lida confirmou como da pessoa.
            $seus = array_values(array_filter(array_map(fn ($i) => $i['no']['bem']['detalhes']['matricula_explicada'] ?? null, $imoveis),
                fn ($lida) => ($lida['situacao'] ?? null) === 'confirmado'));
            if ($seus) {
                $efeitos[] = 'Se vender '.(count($seus) === 1 ? 'o imóvel'.(filled($seus[0]['titulo'] ?? null) ? ' ('.Str::limit($seus[0]['titulo'], 80).')' : '') : 'um dos '.count($seus).' imóveis confirmados na matrícula')
                    .' agora, a União pode contestar a venda.';
            }
        }

        return compact('meses', 'fora', 'efeitos');
    }

    private static function credito(array $a, array $fontes, array $dados): array
    {
        $renda = $dados['renda'] ?? null;
        if (filled($renda)) {
            $a['fato'] = $renda.' por Mês';
            $a['detalhe'] = 'Presumida';
        } elseif ($fontes) {
            if (isset($fontes['credito_score_pf']) || isset($fontes['credito_score_pj'])) {
                unset($fontes['serasa']);
            }
            $principal = reset($fontes);
            $a['fato'] = $principal['fato'];
        } else {
            return $a;
        }
        $a['comercial'] = true;
        $a['consultado'] = true;
        $a['fonte'] = null;

        return $a;
    }

    private static function acoes(array $a, array $processos, array $fontes): array
    {
        if (! $fontes && ! $processos['total']) {
            return $a;
        }
        $a['consultado'] = true;
        if (! $processos['total']) {
            $fora = array_filter($fontes, fn ($f) => in_array($f['estado'], ['Fora do Ar', 'Em Andamento'], true));

            return ['fato' => 'Nenhum Processo', 'detalhe' => self::plural(count($fontes), 'Fonte', 'Fontes'),
                'selo' => $fora && count($fora) === count($fontes) ? reset($fora)['estado'] : 'Não Encontrado',
                'tom' => $fora && count($fora) === count($fontes) ? reset($fora)['tom'] : 'neutro'] + $a;
        }
        $a['fato'] = self::plural($processos['total'], 'Processo', 'Processos');
        $a['detalhe'] = $processos['reu'] ? 'Parte Ré em '.number_format($processos['reu'], 0, ',', '.') : '';
        [$a['selo'], $a['tom']] = $processos['ativos'] ? [self::plural($processos['ativos'], 'Ativo', 'Ativos'), 'info'] : ['Encontrado', 'info'];
        if ($fontes) {
            // O comprovante remetido é o da fonte com mais processos.
            uasort($fontes, fn ($x, $y) => $y['total'] <=> $x['total']);
            $a['fonte'] = reset($fontes)['chave'];
        } else {
            $a['interna'] = 'patrimonio';
        }
        $a['homonimos'] = $processos['homonimos'];

        return $a;
    }

    /** Dívidas, protestos, certidões e sanções: o fato vem do resultado de cada fonte. */
    private static function porFontes(array $a, array $fontes): array
    {
        if (! $fontes) {
            return $a;
        }
        $principal = reset($fontes);
        $consta = array_filter($fontes, fn ($f) => $f['estado'] === 'Consta');
        $limpas = array_filter($fontes, fn ($f) => in_array($f['estado'], ['Nada Consta', 'Não Encontrado'], true));
        $nomes = fn ($lista) => self::lista(array_map(fn ($f) => self::curto($f), $lista), 3);
        if ($a['chave'] === 'certidoes') {
            $negativas = count(array_filter($fontes, fn ($f) => $f['estado'] === 'Nada Consta'));
            $a['fato'] = $negativas.' de '.self::plural(count($fontes), 'Negativa', 'Negativas');
            if (count($fontes) === 1) {
                $a['fato'] = $principal['estado'] === 'Nada Consta' ? 'Certidão Negativa' : ($consta ? 'Certidão Positiva' : FrasesResultado::rotulo($principal['estado']));
            }
            $a['detalhe'] = $consta ? self::lista(array_map(fn ($f) => self::curto($f), $consta), 2).(count($consta) === 1 ? ' Positiva' : ' Positivas') : $nomes($fontes);
            [$a['selo'], $a['tom']] = $consta ? ['Positiva em '.count($consta), 'restricao']
                : ($negativas === count($fontes) ? ['Nada Consta', 'ok'] : [$principal['estado'], $principal['tom']]);
        } elseif ($consta) {
            $a['fato'] = $principal['fato'];
            $a['detalhe'] = $principal['linhas']['Valor Somado'] ?? $principal['linhas']['Já na Justiça'] ?? '';
            if ($a['chave'] === 'protestos') {
                $n = (int) str_replace('.', '', (string) ($principal['linhas']['Protestos'] ?? 1));
                $data = preg_match('~em (\d{2}/\d{2}/\d{4})~', $principal['fato'], $m) ? $m[1] : null;
                // Sem a soma da fonte, o valor do único protesto vem do fato; com vários, só a soma serve.
                $valor = $principal['linhas']['Valor Somado'] ?? ($n === 1 && preg_match('/de (R\$ [\d.]+,\d{2})/u', $principal['fato'], $v) ? $v[1] : null);
                $a['fato'] = self::plural($n, 'Protesto', 'Protestos');
                $a['detalhe'] = implode(', ', array_filter([$valor, $data ? 'o Mais Recente em '.$data : null]));
            }
            if ($a['chave'] === 'dividas' && filled($principal['linhas']['Já na Justiça'] ?? null) && $principal['linhas']['Já na Justiça'] !== '0') {
                $a['ajuizada'] = true;
            }
            $a['selo'] = 'Consta';
            $a['tom'] = 'restricao';
        } elseif (count($limpas) === count($fontes)) {
            $a['fato'] = match ($a['chave']) {
                'dividas' => 'Nenhuma Dívida Ativa',
                'protestos' => 'Nenhum Protesto',
                'sancoes' => 'Nenhuma Sanção',
                'politico' => 'Nenhum Cargo Encontrado',
                default => 'Nada Consta',
            };
            $a['detalhe'] = $nomes($fontes);
            // Não ter cargo público não é um "limpo": sai neutro, fora da contagem de Nada Consta.
            [$a['selo'], $a['tom']] = $a['chave'] === 'politico' ? ['Não Encontrado', 'neutro'] : ['Nada Consta', 'ok'];
        } else {
            $a['fato'] = $principal['fato'];
            $a['detalhe'] = self::curto($principal);
            $a['selo'] = $principal['estado'];
            $a['tom'] = $principal['tom'];
        }

        return $a;
    }

    /** Nome curto da fonte para o resumo: sigla quando há, sem o órgão. */
    private static function curto(array $fonte): string
    {
        return match (true) {
            $fonte['chave'] === 'pgfn_devedores' => 'PGFN',
            str_starts_with($fonte['chave'], 'cadin') => 'CADIN',
            in_array($fonte['chave'], ['cnd_federal', 'cnd_federal_direta'], true) => 'CND Federal',
            str_starts_with($fonte['chave'], 'cnd_estadual') => 'CND Estadual',
            str_starts_with($fonte['chave'], 'cnd_municipal') => 'CND Municipal',
            str_starts_with($fonte['chave'], 'crf') => 'FGTS',
            preg_match('/^(ceis|cnep|cepim|tcu|cndt|ofac|onu)/', $fonte['chave'], $m) === 1 => strtoupper($m[1]),
            default => Str::before(Str::before($fonte['nome'], ','), ' ('),
        };
    }

    private static function contagem(array $assuntos): array
    {
        $tons = array_count_values(array_filter(array_column($assuntos, 'tom')));
        $contagem = [];
        foreach (['restricao' => ['Com Restrição', 'Com Restrição'], 'alerta' => ['Alerta', 'Alertas'], 'ok' => ['Nada Consta', 'Nada Consta']] as $tom => [$um, $varios]) {
            if (! empty($tons[$tom])) {
                $contagem[] = ['texto' => self::plural($tons[$tom], $um, $varios), 'tom' => $tom];
            }
        }

        return $contagem;
    }

    /** As três partes da faixa saem dos estados do resumo, por regra. Nunca de texto livre. */
    private static function conclusao(bool $pj, array $assuntos, array $contatos): array
    {
        $recente = $contatos['localizacao'][0] ?? null;
        $onde = $recente && $recente['cidade']
            ? ($pj ? 'Sede em ' : 'Último endereço em ').$recente['cidade'].($recente['uf'] ? ', '.$recente['uf'] : '').($recente['inicio'] ? ', desde '.$recente['inicio'] : '')
            : null;
        $partes = [$onde
            ? ['tom' => 'info', 'icone' => 'alfinete', 'texto' => $onde]
            : ['tom' => 'neutro', 'icone' => 'alfinete', 'texto' => 'Nenhum endereço nas fontes consultadas']];

        $pesa = [];
        foreach ($assuntos as $chave => $a) {
            if (! in_array($a['tom'], ['restricao', 'alerta'], true)) {
                if ($chave === 'processos' && ! empty($a['detalhe']) && str_starts_with($a['detalhe'], 'Parte Ré')) {
                    $pesa[1][] = 'parte ré em '.mb_strtolower(str_replace('Parte Ré em ', '', $a['detalhe'])).' processos';
                }

                continue;
            }
            $frase = match ($chave) {
                'dividas' => ! empty($a['ajuizada']) ? 'dívida cobrada na Justiça' : 'dívida ativa',
                'protestos' => mb_strtolower($a['fato']),
                'credito' => 'negativação no crédito',
                'certidoes' => mb_strtolower(str_replace('Positiva em ', '', $a['selo'])).' certidão positiva',
                'sancoes' => 'sanção registrada',
                'imoveis' => $a['tom'] === 'alerta' ? mb_strtolower(str_replace('Penhora em ', '', $a['selo'])).' imóvel penhorado' : 'imóvel com restrição',
                'veiculos' => mb_strtolower(str_replace('Restrição em ', '', $a['selo'])).' veículo com restrição',
                default => mb_strtolower($a['titulo']).' com restrição',
            };
            if ($chave === 'certidoes' && ($n = (int) str_replace('Positiva em ', '', $a['selo'])) > 1) {
                $frase = $n.' certidões positivas';
            }
            if (in_array($chave, ['imoveis', 'veiculos'], true) && ($n = (int) preg_replace('/\D/', '', $a['selo'])) > 1) {
                $frase = $chave === 'imoveis' ? $n.' imóveis penhorados' : $n.' veículos com restrição';
            }
            $pesa[$a['tom'] === 'restricao' ? 3 : 2][] = $frase;
        }
        krsort($pesa);
        $pesa = array_merge(...array_values($pesa ?: [[]]));
        $partes[] = $pesa
            ? ['tom' => 'restricao', 'icone' => 'triangulo', 'texto' => Str::ucfirst(implode(' e ', array_slice($pesa, 0, 2)))]
            : ['tom' => 'ok', 'icone' => 'certo', 'texto' => 'Nada pesa nas fontes consultadas'];

        $limpo = [];
        foreach (['protestos' => 'sem protesto', 'sancoes' => 'sem sanção', 'dividas' => 'sem dívida ativa',
            'certidoes' => 'certidões negativas', 'veiculos' => 'veículos sem restrição'] as $chave => $frase) {
            if (($assuntos[$chave]['tom'] ?? null) === 'ok') {
                $limpo[] = $frase;
            }
        }
        $partes[] = $limpo
            ? ['tom' => 'ok', 'icone' => 'certo', 'texto' => Str::ucfirst(implode(' e ', array_slice($limpo, 0, 2)))]
            : ['tom' => 'neutro', 'icone' => 'info', 'texto' => 'Faltam consultas para confirmar o que está limpo'];

        return $partes;
    }

    private static function atencao(array $assuntos): array
    {
        $itens = array_filter($assuntos, fn ($a) => in_array($a['tom'], ['restricao', 'alerta'], true)
            || ($a['chave'] === 'processos' && str_starts_with((string) $a['detalhe'], 'Parte Ré')));
        uasort($itens, fn ($a, $b) => self::peso($b['tom']) <=> self::peso($a['tom']));

        return array_slice(array_values($itens), 0, 3);
    }

    private static function termos(array $assuntos, array $lista): array
    {
        $presentes = [
            'Certidão Positiva' => ($assuntos['certidoes']['tom'] ?? null) === 'restricao',
            'Dívida Ajuizada' => ! empty($assuntos['dividas']['ajuizada']),
            'Penhora' => ($assuntos['imoveis']['tom'] ?? null) === 'alerta',
            'Protesto' => ($assuntos['protestos']['tom'] ?? null) === 'restricao',
            'Sem Emissão' => in_array('Sem Emissão', array_column($lista, 'selo'), true),
            'Comercial' => (bool) array_filter(array_column($assuntos, 'comercial')),
        ];

        return array_slice(array_intersect_key(self::TERMOS, array_filter($presentes)), 0, 4, true);
    }

    private static function identidade(bool $pj, array $raiz, array $dados): array
    {
        if ($pj) {
            $meta = (array) ($raiz['meta'] ?? []);
            $situacao = TextoComprovante::nome(mb_strtoupper((string) ($meta['situacao_cadastral'] ?? $dados['situacao'] ?? '')));

            return [
                ['rotulo' => 'Situação Cadastral', 'valor' => $situacao ?: 'Não Consultada', 'tom' => match (Str::slug($situacao)) {
                    'ativa' => 'ok', '' => null, default => 'restricao',
                }],
                ['rotulo' => 'Aberta em', 'valor' => TextoComprovante::data($meta['data_inicio_atividade'] ?? null) ?? 'Não Informado', 'tom' => null],
                ['rotulo' => 'Capital Social', 'valor' => TextoComprovante::reais($meta['capital_social'] ?? null) ?? 'Não Informado', 'tom' => null],
                ['rotulo' => 'Porte', 'valor' => TextoComprovante::nome(mb_strtoupper((string) ($meta['porte'] ?? ''))) ?: 'Não Informado', 'tom' => null],
            ];
        }
        $nascimento = collect($dados['identidade'] ?? [])->firstWhere('label', 'Nascimento')['valor'] ?? null;
        $situacao = $dados['situacao'] ?? null;

        return [
            ['rotulo' => 'Nascimento', 'valor' => $nascimento ?: 'Não Informado', 'tom' => null],
            ['rotulo' => 'Idade', 'valor' => isset($dados['resumo']['idade']) ? $dados['resumo']['idade'].' Anos' : 'Não Informada', 'tom' => null],
            ['rotulo' => 'Situação do CPF', 'valor' => $situacao ? Str::title($situacao) : 'Não Consultada', 'tom' => match ($situacao) {
                null => null, 'Regular' => 'ok', 'Pendente de regularização' => 'alerta', default => 'restricao',
            }],
            ['rotulo' => 'Óbito', 'valor' => match ($dados['obito'] ?? null) {
                'Óbito registrado' => 'Óbito Registrado', 'Sem registro de óbito' => 'Nenhum Registro', default => 'Não Consultado',
            }, 'tom' => null],
        ];
    }

    private static function patrimonio(bool $pj, array $imoveis, array $veiculos, array $empresas): array
    {
        $fipe = array_sum(array_map(fn ($v) => TextoComprovante::centavos($v['fipe']) ?? 0, $veiculos));

        return [
            ['icone' => 'casa', 'rotulo' => 'Imóveis', 'n' => $imoveis['total'],
                'apoio' => $imoveis['ufs'] ? 'Em '.self::plural(count($imoveis['ufs']), 'Estado', 'Estados') : 'Sem Estado Informado'],
            ['icone' => 'carro', 'rotulo' => 'Veículos', 'n' => count($veiculos), 'apoio' => $fipe ? 'FIPE '.TextoComprovante::reais($fipe / 100) : 'Sem Valor FIPE'],
            $pj
                ? ['icone' => 'predio', 'rotulo' => 'Participações', 'n' => $empresas['total'], 'apoio' => self::plural($empresas['ativas'], 'Ativa', 'Ativas')]
                : ['icone' => 'predio', 'rotulo' => 'Empresas', 'n' => $empresas['total'], 'apoio' => $empresas['capital'] ? 'Capital Social '.$empresas['capital'] : 'Sem Capital Informado'],
        ];
    }

    /** Linhas da tabela Fontes Consultadas, na ordem do resumo. As comerciais viram uma linha só. */
    private function listaFontes(array $fontes, bool $pj): array
    {
        $lista = $comerciais = [];
        foreach (['identidade' => null, ...array_fill_keys(array_keys(self::ASSUNTOS), null), 'outras' => null] as $assunto => $_) {
            $deste = $assunto === 'identidade' ? [] : ($fontes[$assunto] ?? []);
            if ($assunto === 'identidade') {
                // Situação do CPF e cadastro da empresa abrem a lista.
                foreach ($fontes as $grupo) {
                    foreach ($grupo as $fonte) {
                        if (in_array($fonte['chave'], ['cadastro_pf', 'cadastro'], true)) {
                            $deste[] = $fonte;
                        }
                    }
                }
            } else {
                $deste = array_filter($deste, fn ($f) => ! in_array($f['chave'], ['cadastro_pf', 'cadastro'], true));
            }
            foreach ($deste as $fonte) {
                if ($fonte['comercial']) {
                    $comerciais[] = $fonte + ['assunto' => $assunto];

                    continue;
                }
                $lista[] = [
                    'chave' => $fonte['chave'], 'chaves' => [$fonte['chave']], 'nome' => $fonte['nome'], 'orgao' => $fonte['orgao'],
                    'logo' => $fonte['logo'], 'data' => $fonte['data'], 'comercial' => false, 'anexo' => $fonte['anexo'],
                    'selo' => self::seloFonte($fonte, $assunto), 'tom' => $fonte['tom'], 'resultados' => [$fonte['resultado_id']],
                ];
            }
        }
        if ($comerciais) {
            $temas = [];
            foreach ($comerciais as $fonte) {
                array_push($temas, ...match ($fonte['assunto']) {
                    'onde' => $fonte['chave'] === 'investigativa_cpf' ? ['Localização', 'Família'] : ['Localização'],
                    'veiculos' => ['Veículos'],
                    'credito' => [$pj ? 'Crédito' : 'Renda e Crédito'],
                    default => ['Cadastro'],
                });
            }
            $datas = array_filter(array_map(fn ($f) => TextoComprovante::ordemData($f['data']), $comerciais));
            $lista[] = [
                'chave' => 'comercial', 'chaves' => array_column($comerciais, 'chave'), 'nome' => self::lista($temas, 6), 'orgao' => 'Base Comercial',
                'logo' => null, 'data' => $datas ? date_create_from_format('Ymd', max($datas))->format('d/m/Y') : '', 'comercial' => true,
                'anexo' => null, 'selo' => 'Comercial', 'tom' => 'fonte', 'resultados' => array_column($comerciais, 'resultado_id'),
            ];
        }

        return $lista;
    }

    private static function seloFonte(array $fonte, string $assunto): string
    {
        $fato = $fonte['fato'];

        return match (true) {
            $fonte['chave'] === 'cadastro' && str_starts_with($fato, 'Empresa ') => substr($fato, 8),
            $fonte['chave'] === 'cadastro_pf' && $fonte['estado'] === 'Encontrado' => 'Encontrado',
            $assunto === 'certidoes' && $fonte['estado'] === 'Consta' => 'Positiva',
            $assunto === 'protestos' && $fonte['estado'] === 'Consta' => self::plural((int) str_replace('.', '', (string) ($fonte['linhas']['Protestos'] ?? 1)), 'Protesto', 'Protestos'),
            $fonte['estado'] === 'Encontrado' && preg_match('/^\d/', $fato) === 1 && mb_strlen($fato) <= 20 => $fato,
            default => $fonte['estado'],
        };
    }

    /** Pontos e faixas por ano, só com a data do fato. Pessoa em pontos; empresa em barras por ano. */
    private static function linhaDoTempo(bool $pj, array $contatos, array $empresas, array $imoveis, array $processos, array $fontes): array
    {
        $raias = [];
        $faixas = static fn (array $itens, callable $rotulo) => array_values(array_filter(array_map(
            fn ($i) => $i['inicio'] ? ['inicio' => $i['inicio'], 'fim' => max($i['inicio'], $i['fim'] ?? $i['inicio']), 'rotulo' => $rotulo($i)] : null,
            $itens,
        )));
        if ($pj) {
            $raias['socios'] = ['Sócios', 'pessoas', 'faixas', $faixas($empresas['socios'], fn ($s) => $s['nome'])];
        } else {
            $raias['enderecos'] = ['Endereços', 'alfinete', 'faixas', $faixas($contatos['localizacao'], fn ($e) => $e['cidade'])];
            $raias['empresas'] = ['Empresas', 'predio', 'faixas', $faixas($empresas['lista'], fn ($e) => Str::words($e['nome'], 4, '').', '.$e['papel'])];
        }
        $pontos = [];
        foreach ($imoveis['lista'] as $i) {
            if ($i['inicio']) {
                $pontos['imoveis'][$i['inicio']][] = $i['penhora'] ? 'alerta' : 'ativo';
            }
        }
        foreach ($processos['anos'] as $ano => $p) {
            $pontos['processos'][$ano] = array_fill(0, $p['total'], $p['ativo'] ? 'ativo' : 'arquivado');
        }
        foreach (array_merge($fontes['dividas'] ?? [], $fontes['protestos'] ?? []) as $fonte) {
            foreach (self::itens($fonte['bloco']) as $r) {
                $ano = self::ano($r['inscrita_em'] ?? $r['data_inscricao'] ?? $r['data_protesto'] ?? $r['data'] ?? null);
                if ($ano) {
                    $pontos['dividas'][$ano][] = preg_match('/ajuiz/iu', (string) ($r['situacao'] ?? '')) ? 'grave' : 'alerta';
                }
            }
        }
        $gravidade = ['grave' => 0, 'alerta' => 1, 'ativo' => 2, 'arquivado' => 3];
        foreach ($pontos as &$porAno) {
            ksort($porAno);
            foreach ($porAno as &$marcasAno) {
                usort($marcasAno, fn ($a, $b) => $gravidade[$a] <=> $gravidade[$b]);
            }
        }
        unset($porAno, $marcasAno);
        foreach (['imoveis' => ['Imóveis', 'casa'], 'processos' => ['Processos', 'balanca'], 'dividas' => ['Dívidas', 'dinheiro']] as $chave => [$titulo, $icone]) {
            $raias[$chave] = [$titulo, $icone, 'pontos', $pontos[$chave] ?? []];
        }

        $anos = [];
        foreach ($raias as [, , $tipo, $itens]) {
            if ($tipo === 'faixas') {
                array_push($anos, ...array_column($itens, 'inicio'), ...array_column($itens, 'fim'));
            } else {
                array_push($anos, ...array_keys($itens));
            }
        }
        if (! $anos) {
            return [];
        }
        $fim = max((int) date('Y'), max($anos));
        $inicio = max(min($anos), $fim - 11);
        $desde = $fim - 2;
        $recentes = static fn (string $chave, ?string $tipo = null) => array_sum(array_map(
            fn ($ano, $marcas) => $ano >= $desde ? count($tipo ? array_keys($marcas, $tipo, true) : $marcas) : 0,
            array_keys($pontos[$chave] ?? []), $pontos[$chave] ?? [],
        ));

        return [
            'inicio' => $inicio, 'fim' => $fim, 'agrupado' => min($anos) < $inicio, 'barras' => $pj,
            'raias' => array_map(fn ($r) => ['titulo' => $r[0], 'icone' => $r[1], 'tipo' => $r[2], 'itens' => $r[2] === 'faixas' ? array_slice($r[3], 0, 4) : $r[3],
                'mais' => $r[2] === 'faixas' ? max(0, count($r[3]) - 4) : 0, 'total' => $r[2] === 'faixas' ? count($r[3]) : array_sum(array_map('count', $r[3]))], $raias),
            'desde' => $desde,
            'recentes' => array_values(array_filter([
                [$n = $recentes('dividas'), $n === 1 ? 'Dívida' : 'Dívidas'],
                [$n = $recentes('processos'), $n === 1 ? 'Processo' : 'Processos'],
                [$n = $recentes('imoveis', 'alerta'), $n === 1 ? 'Penhora' : 'Penhoras'],
            ], fn ($r) => $r[0] > 0)),
        ];
    }

    private static function mapas(array $contatos, array $imoveis, array $processos): array
    {
        $enderecos = array_count_values(array_filter(array_column($contatos['localizacao'], 'uf')));
        arsort($enderecos);
        $mapas = [
            ['titulo' => 'Imóveis', 'icone' => 'casa', 'ufs' => $imoveis['ufs']],
            ['titulo' => 'Endereços', 'icone' => 'alfinete', 'ufs' => $enderecos],
            ['titulo' => 'Processos', 'icone' => 'balanca', 'ufs' => $processos['ufs']],
        ];
        $soma = [];
        foreach ($mapas as $mapa) {
            foreach ($mapa['ufs'] as $uf => $n) {
                $soma[$uf] = ($soma[$uf] ?? 0) + $n;
            }
        }
        arsort($soma);

        return [
            'lista' => $mapas,
            'resumo' => $soma ? Uf::nome(array_key_first($soma)).' em '.number_format(reset($soma), 0, ',', '.')
                .' de '.self::plural(array_sum($soma), 'Registro', 'Registros') : 'Nenhum Registro com Estado',
        ];
    }
}
