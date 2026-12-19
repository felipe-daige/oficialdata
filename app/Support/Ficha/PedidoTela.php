<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use App\Services\Api\DocumentosPessoaApi;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\LeitorResultados;
use App\Support\Reports\LaudoImovel;
use App\Support\Reports\LaudoPessoa;
use App\Support\Uf;
use Illuminate\Support\Str;

/**
 * Qual tela o pedido abre e com que dados (16/12/2026). Cada pedido tem um endereço só (`/app/pedido/{codigo}`): enquanto
 * roda, a tela de processamento do tipo dele; pronto, a tela de resultado. Os dados saem do que a OficialData devolveu
 * (`andamento` ao vivo, `dados.motor` guardado). Nada aqui inventa: o que a API não disse fica de fora, e pedido sem os
 * dados novos abre a ficha simples (`ficha.area.ficha`).
 *
 * CPF e CNPJ não passam por aqui: só nomes, como no resto da área.
 */
class PedidoTela
{
    /** Estados que têm tela própria de processamento. Os outros (Pix, orçamento, vigia, monitor...) usam a ficha simples. */
    private const COM_PROCESSANDO = ['producao'];

    private const POSITIVA = LeitorResultados::POSITIVA;

    /**
     * A tela e os dados do pedido, ou nulo quando a ficha simples é a tela.
     *
     * @param  array<string, mixed>  $c  AreaFicha::cartao()
     * @param  array<string, mixed>|null  $andamento  o `andamento` da OficialData, quando já se sabe
     * @return array{nome: string, script: string, escura: bool, dados: array<string, mixed>}|null
     */
    public function de(FichaPedido $p, array $c, ?array $andamento = null): ?array
    {
        if (in_array($c['estado'], self::COM_PROCESSANDO, true)) {
            $familia = $this->familia($p);

            return ['nome' => 'processando-'.$familia, 'script' => in_array($familia, ['relatorio', 'kit', 'locacao'], true) ? 'processando-montagem' : 'processando-'.$familia, 'escura' => true, 'dados' => $this->processando($p, $c, $andamento)];
        }
        if ($c['estado'] !== 'pronto') {
            return null;
        }
        $resultado = $this->resultado($p, $c);

        if ($resultado === null) {
            return null;
        }
        $dados = $this->comum($p, $c);
        if ($resultado[0] === 'resultado-matricula') {
            $dados = array_intersect_key($dados, array_flip(['pdf', 'feito', 'feitos']));
        }

        return ['nome' => $resultado[0], 'script' => in_array($resultado[0], ['resultado-compra', 'resultado-anunciar'], true) ? 'resultado-laudo' : $resultado[0], 'escura' => false, 'dados' => $dados + $resultado[1]];
    }

    /** A família do pedido: as telas de processamento mudam com o que está sendo feito. */
    public function familia(FichaPedido $p): string
    {
        $modo = PedidoFichaService::modoDe((string) $p->produto);
        if ($modo !== 'documento') {
            return ['bens' => 'bens', 'locacao' => 'locacao', 'escritura' => 'kit'][$modo] ?? 'relatorio';
        }
        $doc = DocumentosFicha::doProduto((string) $p->produto);

        return match (true) {
            ($doc['campos'] ?? null) === 'leitura' => 'leitura',
            ($doc['doc'] ?? null) === DocumentosPessoaApi::NACIONAL => 'processos',
            // Localizar pessoa responde um lugar: a espera é o mapa. O CPF pelo nome procura numa lista, como as certidões.
            DocumentosFicha::exigeLogin((string) $p->produto) && ($doc['slug'] ?? null) !== DocumentosPessoaApi::NOME => 'endereco',
            in_array($doc['campos'] ?? null, ['consulta-pessoa', 'iptu'], true) => 'certidao',
            in_array($doc['doc'] ?? null, ['pesquisa-previa', 'pesquisa-nacional'], true) => 'bens',
            default => 'cartorio',
        };
    }

    /** @return array<string, mixed> o que toda tela usa */
    private function comum(FichaPedido $p, array $c): array
    {
        $d = (array) $p->dados;

        return [
            'ficha' => $c['ficha'], 'titulo' => $c['titulo'], 'onde' => $c['onde'], 'cidade' => $c['cidade'], 'modo' => $c['modo'],
            'nome' => LaudoImovel::nome(data_get($d, 'pessoa.nome')) ?: null,
            // Como a tela chama a pessoa: o primeiro nome; empresa, o nome inteiro ("F. D. D. Serviços" não vira "F.").
            'curto' => self::curto(data_get($d, 'pessoa.nome'), data_get($d, 'pessoa.documento')),
            'fiador' => LaudoImovel::nome(data_get($d, 'fiador.nome')) ?: null,
            'fiadorCurto' => self::curto(data_get($d, 'fiador.nome'), data_get($d, 'fiador.documento')),
            'ufs' => array_values(array_filter((array) ($d['ufs'] ?? [$d['uf'] ?? null]))),
            'pdf' => $c['pdf'] ?? null, 'ate' => $c['ate'] ?? null, 'paginas' => $c['paginas'] ?? null, 'pronta' => $c['pronta'] ?? null,
            'feito' => $c['url'].'/feito', 'feitos' => $c['feitos'] ?? [], 'pedirDeNovo' => $c['pedirDeNovo'],
        ];
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    public function processando(FichaPedido $p, array $c, ?array $andamento): array
    {
        $familia = $this->familia($p);
        $inicio = $p->pago_em ?? $p->created_at;
        $comum = $this->comum($p, $c) + [
            'inicio' => $inicio?->toIso8601String(), 'agora' => now()->toIso8601String(), 'final' => null,
            'prazo' => DocumentosFicha::doProduto((string) $p->produto)['prazo'] ?? null,
        ];

        return $comum + match ($familia) {
            'relatorio' => ['perguntas' => $this->perguntasImovel($c['modo'], $andamento)] + $this->fita($andamento),
            'kit' => ['perguntas' => $this->perguntasKit($andamento)] + $this->fita($andamento),
            'locacao' => ['perguntas' => $this->perguntasLocacao($comum, $andamento)] + $this->fita($andamento),
            'bens' => ['fontes' => $this->fontesBens($c, $andamento), 'mapa' => $this->mapaBens($comum['ufs'], $andamento)],
            // `consulta`: a base responde um dado, não emite certidão; a tela fala disso.
            'processos', 'certidao', 'endereco' => ['tribunais' => $this->tribunais((array) ($andamento['tribunais'] ?? [])), 'orgao' => $this->orgao($p), 'consulta' => self::TEXTOS_CONSULTA[Str::after((string) $p->produto, 'documento-')] ?? null]
                + ($familia === 'processos' ? [] : ['quem' => $this->quem($p), 'lista' => self::LISTAS[Str::after((string) $p->produto, 'documento-')] ?? null]),
            'cartorio' => ['cartorio' => (array) ($andamento['cartorio'] ?? []), 'emissor' => $this->emissor($p, $c),
                // Certidão digital do registro de imóveis: 4 horas úteis (Lei 14.382/2022). As outras dependem do documento.
                'horas' => ($p->dados['documento'] ?? null) === 'inteiro-teor' ? 4 : null,
                'adiantar' => DocumentosFicha::vende(DocumentosFicha::buscar(DocumentosPessoaApi::NACIONAL)) ? MarcaFicha::url('/app/certidoes/'.DocumentosPessoaApi::NACIONAL.'/pedir') : null],
            default => [],
        };
    }

    /**
     * O processamento com a resposta já chegada: as mesmas telas mostram o fim (o sinal acende, a pasta fecha, a certidão
     * é carimbada) antes de o endereço trocar para o resultado.
     *
     * @param  array<string, mixed>  $c  o cartão já pronto
     * @return array<string, mixed>
     */
    public function chegada(FichaPedido $p, array $c): array
    {
        $r = (array) data_get($p->dados, 'motor.resultado', []);
        $tela = $this->processando($p, $c, null);
        $final = ['tom' => $c['tom'] ?? 'info', 'frase' => $c['resumo'] ?? 'Está pronto.', 'botao' => 'Ver o resultado'];

        if (DocumentosFicha::exigeLogin((string) $p->produto) || $p->produto === 'documento-empresas-socio') {
            $achou = data_get($r, 'empresas.situacao') === 'achou' || in_array(data_get($r, 'endereco.situacao'), ['achou', 'sem_data'], true) || data_get($r, 'candidatos.situacao') === 'achou'
                || array_filter([data_get($r, 'endereco.telefones'), data_get($r, 'endereco.emails')]) !== [];

            return array_replace($tela, ['veredito' => $achou ? 'achou' : 'vazio', 'placa' => $achou ? $this->placa((array) ($r['endereco'] ?? [])) : null,
                'final' => ['tom' => 'limao', 'frase' => 'Resposta recebida', 'botao' => 'Ver o resultado']]);
        }

        return match ($this->familia($p)) {
            'relatorio' => array_replace($tela, [
                'perguntas' => array_map(fn ($q) => ['pergunta' => $q['pergunta'], 'onde' => '', 'estado' => 'respondida', 'resposta' => $q['resposta'], 'cor' => $q['cor']],
                    (array) data_get($r, 'laudo.perguntas', [])) ?: $tela['perguntas'],
                'final' => ['tom' => data_get($r, 'laudo.sinal.cor') ?? $final['tom'], 'frase' => data_get($r, 'laudo.sinal.titulo') ?? $final['frase'], 'botao' => 'Ver o porquê'],
            ]),
            'kit' => array_replace($tela, ['perguntas' => $this->documentosDoKit($r) ?: $tela['perguntas'],
                'final' => ['tom' => 'limao', 'frase' => 'Pasta pronta: '.Str::lcfirst((string) ($c['nota'] ?? 'kit pronto')).'.', 'botao' => 'Abrir a pasta']]),
            'locacao' => array_replace($tela, ['perguntas' => $this->respostasLocacao($tela, $r), 'final' => ['botao' => 'Ver o porquê', 'frase' => $c['resumo'] ?? 'O resultado está pronto.', 'tom' => $c['tom'] ?? 'info']]),
            'bens' => array_replace($tela, ['bens' => $this->bens($r), 'final' => ['tom' => 'limao', 'frase' => $c['resumo'] ?? 'A pesquisa terminou.', 'botao' => 'Ver onde fica cada um']]),
            'processos' => array_replace($tela, ['tribunais' => $this->tribunais((array) ($r['tribunais'] ?? [])), 'processos' => $this->processos($r),
                'final' => ['tom' => 'limao', 'frase' => 'Todos os arquivos conferidos', 'botao' => 'Abrir a ficha da pessoa']]),
            'certidao' => array_replace($tela, ['veredito' => $this->veredito($r, $c), 'final' => ['tom' => 'limao', 'frase' => 'Certidão recebida', 'botao' => 'Abrir a certidão']]),
            'leitura' => array_replace($tela, ['leitura' => $this->matricula($p), 'final' => ['tom' => 'limao', 'frase' => 'Li a matrícula inteira', 'botao' => 'Ver a explicação']]),
            default => array_replace($tela, ['final' => ['tom' => 'limao', 'frase' => 'O documento chegou', 'botao' => 'Abrir o documento']]),
        };
    }

    /* ------------------------------------------------------------------ processando */

    /** @return array{fita: list<array{e: string, a: bool}>, total: int, respondidas: int} uma casa por consulta */
    private function fita(?array $a): array
    {
        $fita = array_map(fn ($x) => ['e' => (string) ($x['estado'] ?? 'fila'), 'a' => (bool) ($x['achou'] ?? false)], (array) ($a['consultas'] ?? []));

        return ['fita' => $fita, 'total' => count($fita), 'respondidas' => count(array_filter($fita, fn ($x) => in_array($x['e'], ['feita', 'falhou'], true)))];
    }

    private static function etapa(?array $a, string $chave): string
    {
        return (string) (collect((array) ($a['etapas'] ?? []))->firstWhere('chave', $chave)['estado'] ?? 'pendente');
    }

    /**
     * Uma pergunta com o que já se sabe dela. Enquanto roda, só dizemos quantas consultas responderam: a resposta vem
     * inteira no fim, para não dar por certo o que a leitura da matrícula ainda pode mudar.
     *
     * @param  list<array<string, mixed>>  $consultas
     * @return array{pergunta: string, onde: string, estado: string, resposta: ?string, cor: ?string}
     */
    private static function pergunta(string $pergunta, array $consultas, ?string $espera, string $procurando = 'perguntando aos tribunais'): array
    {
        $total = count($consultas);
        $feitas = count(array_filter($consultas, fn ($x) => in_array($x['estado'] ?? '', ['feita', 'falhou'], true)));
        if ($espera === null && $total > 0 && $feitas === $total) {
            return ['pergunta' => $pergunta, 'onde' => '', 'estado' => 'respondida', 'resposta' => $total === 1 ? 'Conferido' : $total.' consultas feitas', 'cor' => 'cinza'];
        }

        return ['pergunta' => $pergunta, 'onde' => $espera ?? ($total > 0 ? $procurando.', '.$feitas.' de '.$total : $procurando), 'estado' => 'correndo', 'resposta' => null, 'cor' => null];
    }

    /** @return list<array<string, mixed>> */
    private function perguntasImovel(string $modo, ?array $a): array
    {
        $espera = match (true) {
            self::etapa($a, 'identificacao') !== 'feita' => 'o cartório está emitindo a matrícula',
            self::etapa($a, 'principal') !== 'feita' => 'lendo a matrícula',
            default => null,
        };
        $consultas = (array) ($a['consultas'] ?? []);
        $de = fn (array $papeis) => array_values(array_filter($consultas, fn ($x) => in_array($x['papel'] ?? null, $papeis, true)));
        $quem = $de(['vendedor', 'co_dono', 'conjuge']);
        $donos = array_values(array_filter($consultas, fn ($x) => str_starts_with((string) ($x['papel'] ?? ''), 'dono')));
        $prefeitura = $de(['prefeitura']);
        $lida = fn (string $pergunta) => ['pergunta' => $pergunta, 'onde' => $espera ?? 'conferindo com as certidões', 'estado' => 'correndo', 'resposta' => null, 'cor' => null];
        $anunciar = $modo === 'anunciar';

        return array_values(array_filter([
            $lida($anunciar ? 'O dono confere com a matrícula?' : 'Quem vende é o dono?'),
            $lida('A matrícula tem penhora ou dívida?'),
            self::pergunta($anunciar ? 'O dono tem dívidas ou processos?' : 'Quem vende tem dívidas ou processos?', $quem, $quem === [] ? ($espera ?? 'na fila') : null),
            $anunciar ? null : self::pergunta('Os donos anteriores têm processos?', $donos, $donos === [] ? ($espera ?? 'conferindo a lista de donos') : null),
            $prefeitura === [] && $espera === null ? null : self::pergunta('O IPTU está em dia?', $prefeitura, $prefeitura === [] ? $espera : null, 'perguntando à prefeitura'),
        ]));
    }

    /** @return list<array<string, mixed>> */
    private function perguntasKit(?array $a): array
    {
        $saida = [['pergunta' => 'Inteiro teor da matrícula', 'onde' => 'o cartório está emitindo', 'estado' => 'correndo', 'resposta' => null, 'cor' => null]];
        if (self::etapa($a, 'identificacao') === 'feita') {
            $saida[0] = ['estado' => 'respondida', 'resposta' => 'Com fé pública', 'cor' => 'verde', 'onde' => ''] + $saida[0];
        }
        foreach ((array) ($a['consultas'] ?? []) as $x) {
            if (($x['etapa'] ?? null) !== 'processos' || count($saida) >= 12) {
                continue;
            }
            $feita = in_array($x['estado'], ['feita', 'falhou'], true);
            $saida[] = ['pergunta' => trim((string) $x['nome'].(filled($x['pessoa'] ?? null) ? ', '.LaudoImovel::nome($x['pessoa']) : '')), 'onde' => $x['estado'] === 'agora' ? 'emitindo' : 'na fila',
                'estado' => $feita ? 'respondida' : 'correndo', 'resposta' => $feita ? ($x['estado'] === 'feita' ? 'Na pasta' : 'Não saiu agora') : null, 'cor' => $feita ? ($x['estado'] === 'feita' ? 'verde' : 'cinza') : null];
        }
        if (count($saida) === 1) {
            foreach (['Certidões do vendedor', 'Protestos em cartório'] as $nome) {
                $saida[] = ['pergunta' => $nome, 'onde' => 'esperando o inteiro teor', 'estado' => 'correndo', 'resposta' => null, 'cor' => null];
            }
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> */
    private function documentosDoKit(array $r): array
    {
        return array_map(fn ($d) => ['pergunta' => trim((string) ($d['documento'] ?? 'Documento').(filled($d['pessoa'] ?? null) ? ', '.LaudoImovel::nome($d['pessoa']) : '')), 'onde' => '', 'estado' => 'respondida',
            'resposta' => empty($d['emitida']) ? 'Não saiu' : (string) ($d['resultado'] ?? 'Emitida'), 'cor' => empty($d['emitida']) ? 'amarelo' : 'verde'],
            array_slice(array_filter((array) ($r['documentos'] ?? []), 'is_array'), 0, 12));
    }

    /** @return list<array<string, mixed>> */
    private function perguntasLocacao(array $comum, ?array $a): array
    {
        $primeiro = $comum['curto'] ?? 'A pessoa';
        $consultas = (array) ($a['consultas'] ?? []);
        $doFiador = fn (array $x) => str_starts_with((string) ($x['etapa'] ?? ''), 'fiador') || ($x['papel'] ?? null) !== null;
        $do = fn (array $temas, bool $fiador) => array_values(array_filter($consultas, fn ($x) => $doFiador($x) === $fiador && in_array($x['tema'] ?? null, $temas, true)));
        $saida = [
            self::pergunta($primeiro.' tem processos?', $do(['processos', 'certidoes'], false), null) + ['dono' => 'inquilino'],
            self::pergunta($primeiro.' tem protestos ou dívidas?', $do(['protestos', 'dividas'], false), null, 'nos cartórios de protesto') + ['dono' => 'inquilino'],
            self::pergunta('A renda e o crédito cobrem o aluguel?', $do([null, 'sancoes'], false), null, 'consultando o crédito') + ['dono' => 'inquilino'],
        ];
        if ($comum['fiador'] !== null) {
            $doFiadorPrimeiro = $comum['fiadorCurto'] ?? 'o fiador';
            $matricula = collect($consultas)->contains(fn ($x) => ($x['etapa'] ?? null) === 'fiador_matricula' && ($x['estado'] ?? null) === 'feita');
            array_push($saida,
                self::pergunta('O imóvel oferecido é mesmo de '.$doFiadorPrimeiro.'?', [], $matricula ? 'lendo a matrícula' : 'o cartório está emitindo') + ['dono' => 'fiador'],
                self::pergunta($doFiadorPrimeiro.' tem processos ou dívidas?', array_values(array_filter($consultas, fn ($x) => $doFiador($x) && ($x['etapa'] ?? null) !== 'fiador_matricula')), null) + ['dono' => 'fiador'],
                self::pergunta('Quem precisa assinar a fiança?', [], $matricula ? 'lendo a matrícula' : 'esperando a matrícula') + ['dono' => 'fiador']);
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> as mesmas perguntas, com a resposta do relatório */
    private function respostasLocacao(array $tela, array $r): array
    {
        $inq = (array) (collect((array) ($r['pessoas'] ?? []))->firstWhere('papel', 'inquilino') ?? []);
        $conta = (array) ($r['conta'] ?? []);
        $cobre = data_get($conta, 'inquilino.cobre');
        $fiador = (array) data_get($conta, 'fiador', []);
        $cor = (string) data_get($r, 'fiador.cor', 'amarelo');
        $assina = array_values(array_filter([data_get($fiador, 'conjuge_nome')]));
        $respostas = [
            $this->respostaDoTema($inq, ['processos', 'certidoes'], count((array) ($inq['processos'] ?? []))),
            $this->respostaDoTema($inq, ['protestos', 'dividas'], count((array) ($inq['protestos'] ?? []))),
            is_numeric($cobre) ? [$cobre >= 3 ? 'verde' : ($cobre >= 2 ? 'amarelo' : 'vermelho'), 'Renda de '.str_replace('.', ',', (string) round((float) $cobre, 1)).' vezes o aluguel']
                : ['cinza', data_get($conta, 'inquilino.score') !== null ? 'Score '.data_get($conta, 'inquilino.score') : 'Sem renda estimada'],
            [$cor, $cor === 'vermelho' ? 'Veja o parecer' : 'Conferido na matrícula'],
            [$cor, (string) (data_get($r, 'fiador.rotulo') ?: 'Conferido')],
            ['info', $assina === [] ? 'Só o fiador' : 'O fiador e '.LaudoImovel::nome($assina[0])],
        ];

        return array_values(array_map(fn ($q, $i) => ['estado' => 'respondida', 'onde' => '', 'resposta' => $respostas[$i][1], 'cor' => $respostas[$i][0]] + $q, $tela['perguntas'], array_keys($tela['perguntas'])));
    }

    /** @return array{0: string, 1: string} cor e resposta de um tema da pessoa, sem dar verde ao que não respondeu */
    private function respostaDoTema(array $pessoa, array $temas, int $achados): array
    {
        $fontes = array_filter((array) ($pessoa['fontes'] ?? []), fn ($f) => in_array($f['tema'] ?? null, $temas, true));
        $situacoes = array_column($fontes, 'situacao');

        return match (true) {
            $achados > 0 => ['consta', $achados === 1 ? '1 encontrado' : $achados.' encontrados'],
            in_array(self::POSITIVA, $situacoes, true) => ['consta', 'Consta'],
            $fontes === [] => ['cinza', 'Não consultado'],
            in_array(LeitorResultados::NAO_RESPONDEU, $situacoes, true), in_array(LeitorResultados::INDETERMINADA, $situacoes, true) => ['cinza', 'Faltou resposta'],
            default => ['verde', 'Nada consta'],
        };
    }

    /** @return list<array<string, mixed>> as bases da busca de bens, com o andamento de cada uma */
    private function fontesBens(array $c, ?array $a): array
    {
        $consultas = (array) ($a['consultas'] ?? []);
        $grupos = [
            [['imoveis'], 'Cartórios de imóveis', 'Os estados que você escolheu'],
            [['imoveis_uniao'], 'Imóveis da União', 'Patrimônio da União'],
            [['rural'], 'Terras rurais', 'Cadastro de imóveis rurais'],
            [['valores'], 'Valores a receber', 'Banco Central'],
            [['marcas'], 'Marcas registradas', 'INPI'],
            [['participacoes', 'identificacao'], 'Empresas da pessoa', 'Receita Federal e juntas'],
        ];
        if ($consultas === []) {
            $ufs = (array) ($a['ufs'] ?? []);
            $feitas = count(array_filter($ufs, fn ($u) => in_array($u['estado'] ?? '', ['feita', 'falhou'], true)));

            return [['nome' => 'Cartórios de imóveis', 'onde' => $ufs !== [] ? $feitas.' de '.count($ufs).' estados responderam' : 'Registros de imóveis do estado', 'estado' => 'agora', 'achou' => false]];
        }
        $saida = [];
        foreach ($grupos as [$chaves, $nome, $onde]) {
            $minhas = array_filter($consultas, fn ($x) => in_array($x['grupo'] ?? '', $chaves, true));
            if ($minhas === []) {
                continue;
            }
            $estados = array_column($minhas, 'estado');
            $feitas = count(array_filter($estados, fn ($e) => in_array($e, ['feita', 'falhou'], true)));
            $saida[] = ['nome' => $nome, 'onde' => $onde, 'achou' => in_array(true, array_column($minhas, 'achou'), true),
                'estado' => $feitas === count($estados) ? (in_array('feita', $estados, true) ? 'feita' : 'falhou') : (in_array('agora', $estados, true) || $feitas > 0 ? 'agora' : 'fila')];
        }

        return $saida;
    }

    /** @return array<string, array{c: int, l: int, estado: string}> o Brasil em quadrinhos, com os estados do pedido */
    private function mapaBens(array $ufs, ?array $a): array
    {
        $saida = [];
        foreach (CoberturaFicha::GRADE as $uf => [$coluna, $linha]) {
            $estado = (string) data_get($a, "ufs.{$uf}.estado", '');
            $saida[$uf] = ['c' => $coluna, 'l' => $linha, 'estado' => ! in_array($uf, $ufs, true) ? 'fora' : match ($estado) {
                'ok', 'feita', 'atencao' => 'feita', 'consultando', 'agora' => 'agora', 'problema', 'falhou' => 'falhou', default => $a === null ? 'fila' : 'fila',
            }];
        }

        return $saida;
    }

    /**
     * Um tribunal por gaveta: 1º e 2º grau do mesmo tribunal são um arquivo só.
     *
     * @return list<array{sigla: string, esfera: string, ufs: list<string>, estado: string, n: int}>
     */
    private function tribunais(array $linhas): array
    {
        $ordem = ['agora' => 5, 'achou' => 4, 'fila' => 3, 'conferir' => 2, 'falhou' => 1, 'nada' => 0];
        $saida = [];
        foreach ($linhas as $t) {
            $sigla = (string) ($t['sigla'] ?? '');
            $antes = $saida[$sigla] ?? null;
            // Aberto em um grau e fechado no outro: a gaveta ainda está aberta. Fechado nos dois, vale o que achou.
            $estado = (string) ($t['estado'] ?? 'fila');
            if ($antes !== null && ($ordem[$antes['estado']] ?? 0) > ($ordem[$estado] ?? 0)) {
                $estado = $antes['estado'];
            }
            $saida[$sigla] = ['sigla' => $sigla, 'esfera' => (string) ($t['esfera'] ?? 'superior'), 'ufs' => array_values((array) ($t['ufs'] ?? [])), 'estado' => $estado, 'n' => ($antes['n'] ?? 0) + (int) ($t['n'] ?? 0)];
        }

        return array_values($saida);
    }

    /**
     * Os tribunais que não responderam, na ordem estadual, federal, trabalhista, superior.
     *
     * @param  list<array{sigla: string, esfera: string, ufs: list<string>, estado: string, n: int}>  $tribunais
     * @return list<array{sigla: string, nome: string}>
     */
    private function faltaram(array $tribunais): array
    {
        $ordem = ['estadual' => 0, 'federal' => 1, 'trabalhista' => 2, 'superior' => 3];
        $faltou = array_values(array_filter($tribunais, fn ($t) => in_array($t['estado'], ['falhou', 'conferir'], true)));
        usort($faltou, fn ($a, $b) => ($ordem[$a['esfera']] ?? 9) <=> ($ordem[$b['esfera']] ?? 9));

        return array_map(function ($t) {
            $ufs = $t['ufs'];
            if ($t['esfera'] === 'estadual' && count($ufs) === 1) {
                $nome = Uf::nome($ufs[0]);
            } elseif ($t['esfera'] !== 'estadual' && $ufs !== []) {
                $lista = count($ufs) > 1 ? implode(', ', array_slice($ufs, 0, -1)).' e '.end($ufs) : $ufs[0];
                $nome = $t['sigla'].' ('.$lista.')';
            } else {
                $nome = $t['sigla'];
            }

            return ['sigla' => $t['sigla'], 'nome' => $nome];
        }, $faltou);
    }

    /**
     * @param  list<array{estado: string, n: int}>  $tribunais  já com os graus juntos
     * @return array{total: int, nada: int, sem: int, com: int}
     */
    private function contagem(array $tribunais): array
    {
        $c = ['total' => count($tribunais), 'nada' => 0, 'sem' => 0, 'com' => 0];
        foreach ($tribunais as $t) {
            if (in_array($t['estado'], ['falhou', 'conferir'], true)) {
                $c['sem']++;
            } elseif ($t['estado'] === 'achou' || $t['n'] > 0) {
                $c['com']++;
            } elseif ($t['estado'] === 'nada') {
                $c['nada']++;
            }
        }

        return $c;
    }

    private function orgao(FichaPedido $p): string
    {
        $doc = DocumentosFicha::doProduto((string) $p->produto);

        return (string) (OrgaosFicha::emissor((string) ($doc['slug'] ?? '')) ?? 'órgão emissor');
    }

    /** Quem está sendo procurado: a pessoa, a empresa ou, na certidão de IPTU, a inscrição do imóvel. */
    private function quem(FichaPedido $p): array
    {
        if (filled($inscricao = data_get($p->dados, 'iptu.inscricao'))) {
            return ['rotulo' => 'Inscrição do IPTU', 'nome' => (string) $inscricao];
        }
        $documento = (string) preg_replace('/[^A-Za-z0-9]/', '', (string) data_get($p->dados, 'pessoa.documento'));

        return ['rotulo' => strlen($documento) === 14 ? 'Empresa' : 'Pessoa', 'nome' => LaudoImovel::nome(data_get($p->dados, 'pessoa.nome')) ?: null];
    }

    /**
     * A placa de rua do fim do mapa: o endereço mais novo da base ou, quando ela não diz a data, quantos contatos trouxe.
     *
     * @param  array<string, mixed>  $e  `resultado.endereco` da API
     * @return array{titulo: string, apoio: string, visto: ?string}|null
     */
    private function placa(array $e): ?array
    {
        $principal = (array) ($e['principal'] ?? []);
        if (filled($principal['rua'] ?? null)) {
            return ['titulo' => (string) $principal['rua'], 'apoio' => implode(', ', array_filter([$principal['bairro'] ?? null, $principal['cidade'] ?? null])), 'visto' => $principal['visto_em'] ?? null];
        }
        $partes = [];
        foreach ([['outros', 'endereço', 'endereços'], ['telefones', 'telefone', 'telefones'], ['emails', 'e-mail', 'e-mails']] as [$chave, $um, $varios]) {
            if (($n = count((array) ($e[$chave] ?? []))) > 0) {
                $partes[] = $n.' '.($n === 1 ? $um : $varios);
            }
        }

        return $partes === [] ? null : ['titulo' => array_shift($partes), 'apoio' => implode(' e ', $partes), 'visto' => null];
    }

    private function emissor(FichaPedido $p, array $c): string
    {
        return $c['cidade'] !== '' ? 'Cartório de '.explode(',', $c['cidade'])[0] : 'Cartório de imóveis';
    }

    /* ------------------------------------------------------------------ resultado */

    /** @return array{0: string, 1: array<string, mixed>}|null */
    private function resultado(FichaPedido $p, array $c): ?array
    {
        $r = (array) data_get($p->dados, 'motor.resultado', []);
        $lida = data_get($p->dados, 'motor.leitura.estado');
        if ($lida === 'concluida' && ! is_array(data_get($p->dados, 'motor.leitura.atos'))) {
            // Lida antes de 16/12/2026, sem os atos: a ficha simples tem a explicação.
            return null;
        }
        if ($lida === 'concluida') {
            return ['resultado-matricula', ['matricula' => self::limpar(MatriculaExplicada::de($p, $c['daConta'] ?? false))]];
        }
        if ($p->produto === 'documento-empresas-socio') {
            return is_array($r['empresas'] ?? null) ? ['resultado-empresas', DadosDaPessoa::empresas($p, $r['empresas'])] : null;
        }
        if (DocumentosFicha::exigeLogin((string) $p->produto)) {
            // Sem o dado (vencido e apagado) vale a ficha simples.
            return match (true) {
                is_array($r['endereco'] ?? null) => ['resultado-endereco', $this->endereco($p, $r['endereco'])],
                is_array($r['candidatos'] ?? null) => ['resultado-endereco', $this->candidatos($p, $r['candidatos'])],
                default => null,
            };
        }
        switch ($this->familia($p)) {
            case 'relatorio':
                return is_array($r['laudo'] ?? null) && $c['modo'] !== 'vigia'
                    ? [$c['modo'] === 'anunciar' ? 'resultado-anunciar' : 'resultado-compra', ['laudo' => $this->laudo($r), 'pessoas' => $this->pessoas($r), 'processosOnus' => $this->processosOnus($r)]] : null;
            case 'processos':
                if (($pessoa = $this->pessoas($r)[0] ?? null) === null) {
                    return null;
                }
                $tipo = data_get($r, 'pessoas.0.tipo_pessoa');
                $doc = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) data_get($p->dados, 'pessoa.documento', '')));
                $pessoa['pj'] = $tipo !== null ? $tipo === 'PJ' : strlen($doc) === 14;
                $pessoa['mascara'] = match (strlen($doc)) {
                    11 => FichaDaPessoa::mascarar($doc),
                    14 => '••.'.substr($doc, 2, 3).'.'.substr($doc, 5, 3).'/'.substr($doc, 8, 4).'-••',
                    default => null,
                };
                $tribunais = $this->tribunais((array) ($r['tribunais'] ?? []));

                foreach ($tribunais as $i => $tribunal) {
                    $tribunais[$i]['logo'] = OrgaosFicha::logos([strtolower($tribunal['sigla'])])[0] ?? null;
                }

                return ['resultado-pessoa', ['pessoa' => $pessoa, 'processos' => $this->processos($r), 'tribunais' => $tribunais, 'devolvido' => (float) $p->devolvido,
                    'reconsultar' => $p->devolvido > 0 && filled(data_get($p->dados, 'pessoa.documento')) && config('app.ficha_compra') ? $p->naArea().'/reconsultar' : null,
                    'termos' => MarcaFicha::urlOficialData('/termos'), 'privacidade' => MarcaFicha::urlOficialData('/privacidade'),
                    'novoPedido' => $p->exists && $p->devolvido > 0 ? $p->reconsulta()?->naArea() : null,
                    'faltaram' => $this->faltaram($tribunais), 'contagem' => $this->contagem($tribunais)]];
            case 'bens':
                return isset($r['bens']) ? ['resultado-bens', ['bens' => $this->bens($r), 'faixa' => data_get($r, 'termometro.faixa'), 'cobertura' => (array) ($r['ufs'] ?? []), 'mapa' => CoberturaFicha::GRADE, 'resumo' => $c['resumo'] ?? null,
                    'fontes' => array_values(array_map(fn ($f) => ['logo' => self::logoFonte($f), 'nome' => (string) ($f['nome'] ?? ''), 'uf' => $f['uf'] ?? null, 'situacao' => self::situacaoCurta($f['situacao'] ?? null)], (array) ($r['fontes'] ?? [])))]] : null;
            case 'kit':
                return ($r['documentos'] ?? []) !== [] ? ['resultado-kit', ['documentos' => $this->kit($r), 'nota' => $c['nota'] ?? null, 'pessoas' => $this->pessoas($r)]] : null;
            case 'locacao':
                return isset($r['conta']) ? ['resultado-locacao', $this->locacao($r, $c)] : null;
            default:
                return ['resultado-certidao', ['veredito' => $this->veredito($r, $c), 'fontes' => $this->fontes($r), 'emissor' => $this->emissor($p, $c), 'orgao' => $this->orgao($p),
                    'comFe' => in_array('Com fé pública', DocumentosFichaPagina::de((string) (DocumentosFicha::doProduto((string) $p->produto)['slug'] ?? ''))['recebe'] ?? [], true),
                    'lendo' => data_get($c, 'leitura.estado') === 'lendo', 'devolvido' => (float) $p->devolvido]];
        }
    }

    /**
     * A espera das certidões: em que lista o nome é procurado e o que a resposta quer dizer. Como no laudo, a negativa diz o
     * que o órgão achou ("nenhuma dívida encontrada"), nunca que não existe.
     */
    private const LISTAS = [
        DocumentosPessoaApi::EMPRESAS => ['onde' => 'Receita Federal', 'achou' => 'Há empresas', 'vazio' => 'Nenhum vínculo'],
        'certidao-trabalhista' => ['onde' => 'Devedores da Justiça do Trabalho, do TST', 'nada' => 'Nenhuma dívida encontrada na Justiça do Trabalho', 'consta' => 'Há dívida na Justiça do Trabalho', 'botao' => 'Abrir a certidão'],
        'certidao-civel-tj' => ['onde' => 'Ações cíveis do Tribunal de Justiça', 'nada' => 'Nenhuma ação cível encontrada no tribunal', 'consta' => 'Há ação cível no tribunal', 'botao' => 'Abrir a certidão'],
        'certidao-justica-federal' => ['onde' => 'Ações da Justiça Federal', 'nada' => 'Nenhuma ação encontrada na Justiça Federal', 'consta' => 'Há ação na Justiça Federal', 'botao' => 'Abrir a certidão'],
        'protestos' => ['onde' => 'Protestos dos cartórios do Brasil', 'nada' => 'Nenhum protesto encontrado em cartório', 'consta' => 'Há protesto em cartório', 'botao' => 'Ver o resultado'],
        'debitos-federais' => ['onde' => 'Dívidas com a Receita Federal e a União', 'nada' => 'Nenhuma dívida encontrada com a União', 'consta' => 'Há dívida com a União', 'botao' => 'Abrir a certidão'],
        'dividas' => ['onde' => 'Dívida Ativa da União e Cadin', 'nada' => 'Nenhuma dívida nas listas da União', 'consta' => 'Há dívida nas listas da União', 'botao' => 'Ver o resultado'],
        'sancoes' => ['onde' => 'Punições e sanções, do Brasil e de fora', 'nada' => 'Nenhuma sanção encontrada', 'consta' => 'Há sanção nas listas', 'botao' => 'Ver o resultado'],
        'certidao-iptu' => ['onde' => 'Dívidas de IPTU da prefeitura', 'nada' => 'Nenhuma dívida de IPTU encontrada', 'consta' => 'Há dívida de IPTU', 'botao' => 'Abrir a certidão'],
    ];

    private const TEXTOS_CONSULTA = [
        DocumentosPessoaApi::EMPRESAS => ['procurando' => 'Buscando empresas na Receita Federal', 'achou' => 'A busca encontrou empresas', 'vazio' => 'Nenhuma empresa encontrada', 'logo' => '/images/orgaos/mini/receita-federal.webp'],
        DocumentosPessoaApi::ENDERECO => ['procurando' => 'Procurando o endereço mais recente', 'achou' => 'A base tem endereço', 'vazio' => 'A base respondeu: sem endereço', 'carimbo' => 'SEM ENDEREÇO'],
        DocumentosPessoaApi::CONTATOS => ['procurando' => 'Procurando os contatos e endereços', 'achou' => 'A base tem contatos desta pessoa', 'vazio' => 'A base respondeu: sem cadastro', 'carimbo' => 'SEM CADASTRO'],
        DocumentosPessoaApi::COMPLETO => ['procurando' => 'Procurando nas duas bases', 'achou' => 'As bases têm dados desta pessoa', 'vazio' => 'As bases responderam: sem cadastro', 'carimbo' => 'SEM CADASTRO'],
        DocumentosPessoaApi::NOME => ['procurando' => 'Procurando quem tem este nome', 'achou' => 'A base achou quem tem este nome', 'vazio' => 'A base não achou ninguém com este nome', 'carimbo' => 'NINGUÉM'],
    ];

    /**
     * CPF pelo nome: um cartão por pessoa, com os mesmos textos do PDF.
     *
     * @param  array<string, mixed>  $c  `resultado.candidatos` da API
     * @return array<string, mixed>
     */
    private function candidatos(FichaPedido $p, array $c): array
    {
        $l = LaudoPessoa::candidatos($c);

        return [
            'sinal' => $l['sinal'], 'campos' => [], 'limite' => $l['limite'], 'avisos' => [], 'tituloOutros' => '', 'outros' => [], 'telefones' => [], 'emails' => [],
            'candidatos' => array_map(fn (array $x, int $i) => ['criar' => DadosDaPessoa::criar($p, $i), 'nome' => $x['nome'] ?? 'Sem nome na base', 'cpf' => $x['cpf'],
                'campos' => array_values(array_filter([['rotulo' => 'CPF', 'valor' => $x['cpf']],
                    ['rotulo' => 'Nascimento', 'valor' => $x['nascimento'] ?? 'A base não informa'], ($x['sexo'] ?? null) !== null ? ['rotulo' => 'Sexo', 'valor' => $x['sexo']] : null]))], $l['candidatos'], array_keys($l['candidatos'])),
            'copiar' => null, 'devolvido' => (float) $p->devolvido,
        ];
    }

    /**
     * Endereço mais recente, contatos e localização completa, com os mesmos textos do PDF.
     *
     * @param  array<string, mixed>  $e  `resultado.endereco` da API
     * @return array<string, mixed>
     */
    private function endereco(FichaPedido $p, array $e): array
    {
        $l = LaudoPessoa::endereco($e, strlen((string) preg_replace('/[^A-Za-z0-9]/', '', (string) data_get($p->dados, 'pessoa.documento'))) === 14);
        $linhas = fn (array $x) => array_map(fn ($v) => ['valor' => $v[0], 'visto' => $v[1]], $x);
        $campos = array_map(fn ($q) => ['icone' => $q[0], 'rotulo' => $q[1], 'valor' => $q[3]], $l['quadros']);

        return [
            'sinal' => $l['sinal'], 'campos' => $campos, 'limite' => $l['limite'],
            'avisos' => array_map(fn ($a) => ['titulo' => $a['titulo'], 'texto' => $a['significa'].' '.$a['fazer']], $l['pontos']),
            'tituloOutros' => $l['tituloOutros'], 'outros' => $linhas($l['outrosEnderecos']), 'telefones' => $linhas($l['telefones']), 'emails' => $linhas($l['emails']), 'candidatos' => [],
            // Para colar no contrato ou na notificação: uma linha só, sem a data.
            'copiar' => $campos === [] ? null : implode(', ', array_map(fn ($c) => $c['rotulo'] === 'CEP' ? 'CEP '.$c['valor'] : $c['valor'],
                array_filter($campos, fn ($c) => ! in_array($c['rotulo'], ['Visto na base em', 'Aparece em'], true)))),
            'devolvido' => (float) $p->devolvido,
        ];
    }

    /** O laudo do PDF. O motivo pode trazer o documento de quem não tem nome conferido: na tela ele não aparece. */
    private function laudo(array $r): array
    {
        return self::limpar((array) $r['laudo']);
    }

    /** Tira CPF e CNPJ de todo texto de um bloco. */
    private static function limpar(array $bloco): array
    {
        array_walk_recursive($bloco, function (&$v) {
            if (is_string($v)) {
                $v = AreaFicha::semDocumento($v);
            }
        });

        return $bloco;
    }

    /** @return list<array<string, mixed>> as pessoas do resultado, sem documento */
    private function pessoas(array $r): array
    {
        $papeis = ['vendedor' => 'Quem vende', 'co_dono' => 'Outro dono', 'conjuge' => 'Cônjuge do dono', 'inquilino' => 'Inquilino', 'fiador' => 'Fiador', 'pessoa' => 'Pessoa consultada'];

        return array_values(array_map(function (array $p) use ($papeis) {
            $fontes = (array) ($p['fontes'] ?? []);
            $conta = array_count_values(array_map('strval', array_column($fontes, 'situacao')));

            return ['nome' => LaudoImovel::nome($p['nome'] ?? null) ?: 'Nome não informado', 'iniciais' => FichaDaPessoa::iniciais(LaudoImovel::nome($p['nome'] ?? null) ?: '?'),
                'papel' => $papeis[$p['papel'] ?? ''] ?? (str_starts_with((string) ($p['papel'] ?? ''), 'dono') ? 'Dono anterior' : 'Pessoa'), 'chave' => (string) ($p['papel'] ?? ''),
                'consultada' => (bool) ($p['consultada'] ?? true), 'consultas' => count($fontes), 'consta' => $conta[self::POSITIVA] ?? 0, 'processos' => count((array) ($p['processos'] ?? [])),
                // [cor, resposta] por assunto: "nada consta" só quando a fonte respondeu.
                'temas' => ['processos' => $this->respostaDoTema($p, ['processos', 'certidoes'], count((array) ($p['processos'] ?? []))), 'protestos' => $this->respostaDoTema($p, ['protestos'], count((array) ($p['protestos'] ?? [])))],
                'protestos' => count((array) ($p['protestos'] ?? [])), 'semResposta' => $conta[LeitorResultados::NAO_RESPONDEU] ?? 0,
                'fontes' => array_values(array_map(fn ($f) => ['logo' => self::logoFonte($f), 'nome' => LaudoImovel::fonte((string) ($f['rotulo'] ?? '')), 'situacao' => self::situacaoCurta($f['situacao'] ?? null)], array_slice($fontes, 0, 40))),
                'achados' => array_values(array_map(fn ($f) => ['logo' => self::logoFonte($f), 'rotulo' => LaudoImovel::fonte((string) ($f['rotulo'] ?? '')), 'texto' => AreaFicha::semDocumento((string) ($f['status_texto'] ?? ''))],
                    array_slice(array_filter($fontes, fn ($f) => ($f['situacao'] ?? null) === self::POSITIVA), 0, 8)))];
        }, array_filter((array) ($r['pessoas'] ?? []), 'is_array')));
    }

    /** @return list<array<string, mixed>> */
    private function processosOnus(array $r): array
    {
        return array_values(array_map(fn ($p) => ['numero' => \App\Models\Processo::formatarNumero((string) ($p['numero'] ?? '')) ?? (string) ($p['numero'] ?? ''), 'classe' => (string) ($p['classe'] ?? ''), 'ato' => $p['ato'] ?? null,
            'situacao' => $p['situacao'] ?? null], array_filter((array) ($r['processos_onus'] ?? []), 'is_array')));
    }

    /** @return list<array<string, mixed>> os processos da pessoa, do maior valor para o menor */
    private function processos(array $r): array
    {
        $saida = [];
        foreach ((array) data_get($r, 'pessoas.0.processos', []) as $x) {
            $valor = $x['valor'] ?? null;
            $numero = filled($valor) ? (float) str_replace(['R$', '.', ' ', ','], ['', '', '', '.'], (string) $valor) : 0.0;
            $cnj = \App\Models\Processo::formatarNumero((string) ($x['numero'] ?? '')) ?? (string) ($x['numero'] ?? '');
            $tribunal = trim(explode(':', LaudoImovel::fonte((string) ($x['tribunal'] ?? '')))[0]);
            $saida[] = ['numero' => $cnj, 'tribunal' => trim(explode('/', $tribunal)[0]), 'classe' => AreaFicha::semDocumento((string) ($x['classe'] ?? '')) ?: 'Processo', 'distribuicao' => (string) ($x['distribuicao'] ?? ''),
                'ano' => preg_match('/\b(19|20)\d{2}\b/', (string) ($x['distribuicao'] ?? ''), $m) === 1 ? $m[0] : (preg_match('/\.(\d{4})\./', $cnj, $m) === 1 ? $m[1] : null), 'valor' => $valor, 'n' => $numero,
                'fala' => self::emPalavras((string) ($x['classe'] ?? '')), 'local' => filled($x['local'] ?? null) ? AreaFicha::semDocumento((string) $x['local']) : null,
                'cobranca' => $cobranca = preg_match('/despejo|execu|cobran|monit|busca e apre|cumprimento/i', (string) ($x['classe'] ?? '')) === 1,
                'lado' => self::lado($x['polo'] ?? null, (string) ($x['classe'] ?? ''), $cobranca)];
        }
        usort($saida, fn ($a, $b) => $b['n'] <=> $a['n']);
        $visto = [];

        return array_values(array_filter($saida, function ($x) use (&$visto) {
            $chave = preg_replace('/\D/', '', $x['numero']) ?: spl_object_id((object) $x);
            if (isset($visto[$chave])) {
                return false;
            }

            return $visto[$chave] = true;
        }));
    }

    /** De que lado a pessoa está: o polo, quando o tribunal diz; sem ele, só a execução fiscal diz. */
    private static function lado(mixed $polo, string $classe, bool $cobranca): ?string
    {
        $polo = trim((string) $polo);
        if ($polo !== '' && preg_match('/passiv|r[eé]u|executad|requerid|reclamad|impetrad/iu', $polo) === 1) {
            return $cobranca ? 'cobrado' : 'processado';
        }
        if ($polo !== '' && preg_match('/ativ|autor|exequente|requerente|reclamante|impetrante/iu', $polo) === 1) {
            return 'autor';
        }

        return $polo === '' && preg_match('/execu[cç][aã]o fiscal/iu', $classe) === 1 ? 'cobrado' : null;
    }

    /** A classe do processo em palavras de todo dia. Sem certeza, fica a classe como o tribunal escreveu. */
    private static function emPalavras(string $classe): ?string
    {
        $c = mb_strtolower(Str::ascii($classe));

        return match (true) {
            str_contains($c, 'execucao fiscal') => 'Cobrança de imposto ou taxa',
            str_contains($c, 'despejo') => 'Ação de despejo',
            str_contains($c, 'execucao de titulo') => 'Cobrança de dívida com documento assinado',
            str_contains($c, 'busca e apreensao') => 'Financiamento em atraso',
            str_contains($c, 'monitoria') => 'Cobrança de dívida',
            str_contains($c, 'cumprimento de sentenca') => 'Já há decisão, falta cumprir',
            str_contains($c, 'trabalh') => 'Ação trabalhista',
            str_contains($c, 'juizado') => 'Causa pequena, no juizado',
            str_contains($c, 'inventario') || str_contains($c, 'arrolamento') => 'Inventário',
            str_contains($c, 'falencia') || str_contains($c, 'recuperacao judicial') => 'Falência ou recuperação',
            default => null,
        };
    }

    /** @return list<array<string, mixed>> */
    private function bens(array $r): array
    {
        return array_values(array_map(function (array $b) {
            $cidade = trim((string) ($b['municipio'] ?? ''));
            $cartorio = trim((string) ($b['cartorio'] ?? ''));

            return ['tipo' => (string) ($b['tipo'] ?? ''), 'rotulo' => (string) ($b['rotulo'] ?? 'Bem'), 'matricula' => $b['matricula'] ?? null, 'identificador' => $b['identificador'] ?? null, 'cartorio' => $cartorio ?: null,
                'cidade' => $cidade ?: null, 'uf' => $b['uf'] ?? null, 'lugar' => implode('/', array_filter([$cidade, $b['uf'] ?? null])) ?: null, 'vinculo' => $b['vinculo'] ?? null, 'area' => $b['area_ha'] ?? null,
                'endereco' => $b['endereco'] ?? null, 'fonte' => (string) ($b['fonte'] ?? ''), 'de' => (string) ($b['de'] ?? 'pessoa'), 'empresa' => filled($b['empresa'] ?? null) ? LaudoImovel::nome($b['empresa']) : null,
                'pedir' => $b['tipo'] === 'imovel_matriculado' && filled($b['matricula'] ?? null) ? MarcaFicha::url('/app/certidoes/matricula/pedir?'.http_build_query(array_filter(['uf' => $b['uf'] ?? null, 'matricula' => $b['matricula']]))) : null];
        }, array_filter((array) ($r['bens'] ?? []), 'is_array')));
    }

    /** @return list<array<string, mixed>> */
    private function kit(array $r): array
    {
        return array_values(array_map(function (array $d) {
            [$dias, $porque] = self::validade((string) ($d['chave'] ?? ''));
            $emissao = filled($d['emissao'] ?? null) ? \App\Services\Cartorio\LeituraMatricula::data((string) $d['emissao']) : null;

            return ['documento' => (string) ($d['documento'] ?? 'Documento'), 'orgao' => (string) ($d['orgao'] ?? ''), 'pessoa' => LaudoImovel::nome($d['pessoa'] ?? null) ?: null, 'emitida' => ! empty($d['emitida']),
                'resultado' => (string) ($d['resultado'] ?? ''), 'orientacao' => filled($d['orientacao'] ?? null) ? AreaFicha::semDocumento((string) $d['orientacao']) : null,
                'emissao' => $emissao?->format('Y-m-d'), 'dias' => $dias, 'porque' => $porque];
        }, array_filter((array) ($r['documentos'] ?? []), 'is_array')));
    }

    /**
     * Por quantos dias cada certidão costuma valer para a escritura. Só o que tem regra: o inteiro teor é de 30 dias
     * (Decreto 93.240/86, art. 1º, IV) e a CNDT, de 180 (CLT, art. 642-A). Nas outras quem diz é o tabelião.
     *
     * @return array{0: ?int, 1: string}
     */
    private static function validade(string $chave): array
    {
        return match (true) {
            str_contains($chave, 'registradores') => [30, 'Vale 30 dias para a escritura'],
            str_contains($chave, 'cndt') => [180, 'Vale 180 dias'],
            default => [null, 'A validade está na certidão'],
        };
    }

    /** @return array<string, mixed> */
    private function locacao(array $r, array $c): array
    {
        $conta = (array) ($r['conta'] ?? []);
        $f = data_get($r, 'fiador');
        $motivos = fn ($g) => array_values(array_map(fn ($x) => ['cor' => $x['cor'] ?? null, 'texto' => AreaFicha::semDocumento((string) ($x['texto'] ?? ''))], (array) $g));
        $fiadorConta = data_get($conta, 'fiador');

        return ['semaforo' => $r['semaforo'] ?? null, 'rotulo' => $r['rotulo'] ?? null, 'motivos' => $motivos($r['gatilhos'] ?? []), 'garantia' => $r['garantia'] ?? null, 'pessoas' => $this->pessoas($r),
            'aluguel' => $conta['aluguel'] ?? null, 'inquilino' => $conta['inquilino'] ?? null,
            'parecerFiador' => is_array($f) ? ['cor' => $f['cor'] ?? null, 'rotulo' => $f['rotulo'] ?? null, 'motivos' => $motivos($f['gatilhos'] ?? [])] : null,
            'contaFiador' => is_array($fiadorConta) ? array_replace($fiadorConta, ['conjuge_nome' => LaudoImovel::nome($fiadorConta['conjuge_nome'] ?? null) ?: null, 'outros_donos' => array_values(array_map(LaudoImovel::nome(...), (array) ($fiadorConta['outros_donos'] ?? [])))]) : null];
    }

    /**
     * O veredito da certidão: `nada`, `consta`, `naosaiu` ou `pronta` (documento do cartório, que não é certidão de nada consta).
     */
    private function veredito(array $r, array $c): string
    {
        if (isset($r['situacao'])) {
            return match ($r['situacao']) {
                LeitorResultados::NEGATIVA => 'nada', self::POSITIVA => 'consta', LeitorResultados::INDETERMINADA => 'naosaiu', default => 'pronta'
            };
        }
        $situacoes = array_column((array) data_get($r, 'pessoas.0.fontes', []), 'situacao');

        return match (true) {
            $situacoes === [] => 'pronta',
            in_array(self::POSITIVA, $situacoes, true) => 'consta',
            in_array(LeitorResultados::NEGATIVA, $situacoes, true) => 'nada',
            default => 'naosaiu',
        };
    }

    /** @return array{nome: string, src: ?string, iniciais?: string} */
    private static function logoFonte(array $fonte): array
    {
        return OrgaosFicha::daFonte((string) ($fonte['chave'] ?? ''), (string) ($fonte['rotulo'] ?? $fonte['nome'] ?? ''));
    }

    private function fontes(array $r): array
    {
        return array_values(array_map(fn ($f) => ['chave' => (string) ($f['chave'] ?? ''), 'logo' => self::logoFonte($f), 'nome' => LaudoImovel::fonte((string) ($f['rotulo'] ?? '')), 'texto' => AreaFicha::semDocumento((string) ($f['status_texto'] ?? '')),
            'situacao' => self::situacaoCurta($f['situacao'] ?? null)], (array) data_get($r, 'pessoas.0.fontes', [])));
    }

    private static function situacaoCurta(mixed $situacao): string
    {
        return match ($situacao) {
            LeitorResultados::NEGATIVA => 'nada', self::POSITIVA => 'consta', default => 'naosaiu'
        };
    }

    /** @return array<string, mixed> a leitura da matrícula, com nomes no lugar de documentos */
    private function matricula(FichaPedido $p): array
    {
        $l = (array) data_get($p->dados, 'motor.leitura', []);

        return self::limpar([
            'imovel' => (array) ($l['imovel'] ?? []),
            'donos' => array_values(array_map(fn ($d) => ['nome' => LaudoImovel::nome($d['nome'] ?? null) ?: 'Nome ilegível', 'fracao' => $d['fracao'] ?? null, 'estado_civil' => $d['estado_civil'] ?? null, 'regime_bens' => $d['regime_bens'] ?? null,
                'conjuge' => LaudoImovel::nome(data_get($d, 'conjuge.nome')) ?: null, 'falecido' => (bool) ($d['falecido'] ?? false), 'ato' => $d['ato'] ?? null], (array) ($l['donos'] ?? []))),
            'atos' => array_values((array) ($l['atos'] ?? [])),
            'vigentes' => count((array) ($l['onus_vigentes'] ?? [])), 'cancelados' => count((array) ($l['onus_cancelados'] ?? [])),
            'alertas' => array_values(array_map(fn ($a) => ['codigo' => $a['codigo'] ?? null, 'nivel' => $a['nivel'] ?? null, 'texto' => (string) ($a['texto'] ?? ''), 'atos' => $a['atos'] ?? []], (array) ($l['alertas'] ?? []))),
            'ressalva' => $l['ressalva'] ?? \App\Services\Cartorio\LeituraMatricula::RESSALVA,
            'semOnus' => \App\Services\Cartorio\LeituraMatricula::SEM_ONUS,
        ]);
    }

    private static function curto(mixed $nome, mixed $documento): ?string
    {
        $nome = LaudoImovel::nome(is_string($nome) ? $nome : null);
        if ($nome === '') {
            return null;
        }
        $empresa = strlen((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $documento)) === 14;

        return $empresa ? trim((string) preg_replace('/\s+(LTDA|ME|EPP|EIRELI|S\.?\/?A\.?)\.?$/i', '', $nome)) : explode(' ', $nome)[0];
    }
}
