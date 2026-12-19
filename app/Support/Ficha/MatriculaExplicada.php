<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Services\Cartorio\LeituraMatricula;
use App\Support\Cartorio\EmissaoMatricula;
use App\Support\Documento;
use App\Support\Reports\LaudoImovel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class MatriculaExplicada
{
    private const BLOQUEIOS = ['penhora' => 'penhora', 'arresto' => 'arresto', 'sequestro' => 'sequestro', 'indisponibilidade' => 'bloqueio', 'acao_averbada' => 'ação judicial'];

    private const GARANTIAS = ['alienacao_fiduciaria', 'hipoteca'];

    private const REGISTROS = ['usufruto' => 'usufruto', 'servidao' => 'servidão', 'inalienabilidade' => 'proibição de venda', 'impenhorabilidade' => 'proteção contra penhora', 'incomunicabilidade' => 'cláusula de incomunicabilidade', 'compromisso_compra_venda' => 'promessa de venda', 'hipoteca' => 'hipoteca', 'alienacao_fiduciaria' => 'garantia de dívida'];

    private static function documento(FichaPedido $p, array $l): array
    {
        if (! array_key_exists('documento', $l) && $p->exists) {
            // Conferir de novo sob o lock para que duas abas não leiam o mesmo PDF.
            $p->alterarDados(function (array $dados) use ($p) {
                $leitura = data_get($dados, 'motor.leitura');
                if (is_array($leitura) && ! array_key_exists('documento', $leitura)) {
                    $disco = Storage::disk('local');
                    $pdf = $p->pdf();
                    $texto = $pdf && $disco->exists($pdf) ? EmissaoMatricula::texto($disco->path($pdf)) : '';
                    $dados['motor']['leitura']['documento'] = EmissaoMatricula::extrair($texto, EmissaoMatricula::ultimoAto($leitura));
                }

                return $dados;
            });
        }

        return (array) data_get($p->dados, 'motor.leitura.documento');
    }

    private static function leilao(array $ato): bool
    {
        $texto = Str::lower(Str::ascii(implode(' ', [$ato['titulo'] ?? '', $ato['observacao'] ?? '', $ato['trecho'] ?? ''])));

        return ($ato['onus'] ?? '') === 'outro' && preg_match('/\bleil(?:ao|oes)\b/', $texto)
            && preg_match('/restri|somente|apenas|exclusiv|obrigat|devera/', $texto)
            && ! preg_match('/sem restri|cancelad|dispensad|levantamento da restri|leiloes negativos|leilao realizado|venda direta/', $texto);
    }

    public static function de(FichaPedido $p, bool $daConta, bool $publica = false): array
    {
        $l = $p->dados['motor']['leitura'];
        $doc = self::documento($p, $l);
        $data = LeituraMatricula::data($doc['emitido_em'] ?? null);
        $prazo = (int) ($doc['validade_dias'] ?? 0);
        $fim = $prazo > 0 ? $data?->addDays($prazo) : null;
        $venceu = $fim && $fim->toDateString() < now(AreaFicha::FUSO)->toDateString();
        $i = (array) ($l['imovel'] ?? []);
        $imovel = ImoveisDaPessoa::lido($i, (array) ($p->dados['imovel'] ?? []));
        $tipo = $imovel['especie'];
        $numero = (string) $imovel['matricula'];
        if (ctype_digit($numero)) {
            $numero = number_format((int) $numero, 0, ',', '.');
        }
        preg_match('/^(\d{1,2})(?:º|°|\s)/u', (string) $imovel['cartorio'], $cartorio);
        $este = match ($tipo) {
            'apartamento','terreno' => 'este '.$tipo, 'casa' => 'esta casa', default => 'este imóvel',
        };
        $donos = collect($l['donos'] ?? []);
        $nome = $donos->map(fn ($d) => LaudoImovel::nome($d['nome'] ?? null))->filter()->implode(' e ');
        $alertas = collect($l['alertas'] ?? [])->pluck('codigo')->all();
        $tem = fn ($codigo) => in_array($codigo, $alertas, true);
        $vigentes = collect($l['atos'])->filter(fn ($a) => ($a['tipo'] ?? '') === 'onus' && ($a['vigente'] ?? false));
        $consolidado = $tem('consolidacao_fiduciaria');
        $leilao = $consolidado && $vigentes->contains(fn ($a) => self::leilao($a));
        $banco = $donos->count() === 1 && preg_match('/^(?:banco\b|caixa econômica federal\b)/iu', $nome);
        $credora = $banco ? 'o banco' : ($nome ?: 'a credora');
        $artigo = ! $banco ? '' : (preg_match('/^caixa\b/iu', $nome) ? 'a ' : 'o ');
        $bloqueio = $vigentes->first(fn ($a) => isset(self::BLOQUEIOS[$a['onus']]));
        $impede = $vigentes->contains('onus', 'inalienabilidade');
        $falecido = $tem('titular_falecido') || $donos->contains('falecido', true);
        $promessa = $vigentes->firstWhere('onus', 'compromisso_compra_venda');
        $dividas = $vigentes->whereIn('onus', self::GARANTIAS);
        $outros = $vigentes->reject(fn ($a) => isset(self::BLOQUEIOS[$a['onus']]) || in_array($a['onus'], self::GARANTIAS, true) || ($leilao && self::leilao($a)));
        $registro = fn ($a) => self::REGISTROS[$a['onus']] ?? 'outro registro';
        $titulo = match (true) {
            $leilao => "Só $credora pode vender $este, e em leilão.",
            $consolidado => Str::ucfirst($credora)." ficou com $este. Confira se já houve leilão.",
            (bool) $bloqueio => 'Há '.self::BLOQUEIOS[$bloqueio['onus']].' em vigor. Fale com um advogado antes de pagar.',
            $impede => 'Há uma cláusula que impede a venda.',
            $falecido => 'O dono faleceu. A venda passa pelo inventário.',
            (bool) $promessa => 'Este imóvel já foi prometido'.(filled($promessa['credor'] ?? null) ? ' a '.$promessa['credor'] : ' para venda').'.',
            $nome === '' => 'Não conseguimos confirmar quem é o dono.'.($publica ? ' Confira com o cartório.' : ' Confira no PDF.'),
            $dividas->isNotEmpty() => "O imóvel é de $nome, mas garante uma dívida.",
            $outros->isNotEmpty() => "O imóvel é de $nome, com ".$registro($outros->first()).' em vigor.',
            default => "O imóvel é de $nome. Nenhuma dívida em vigor na matrícula.",
        };
        $como = match (true) {
            $leilao => 'Só em leilão público', $consolidado => 'Confira se já houve leilão',
            (bool) $bloqueio => 'Há '.self::BLOQUEIOS[$bloqueio['onus']].' em vigor',
            $impede => 'Venda impedida', $falecido => 'Pelo inventário', (bool) $promessa => 'Venda já prometida',
            $dividas->isNotEmpty() => 'Confira a baixa da dívida', $outros->isNotEmpty() => Str::ucfirst($registro($outros->first())).' em vigor',
            $nome !== '' => 'Não encontramos restrição de venda',
            default => null,
        };
        $placa = match (true) {
            $leilao => 'LEILÃO', ($bloqueio['onus'] ?? null) === 'penhora' => 'PENHORA',
            (bool) $bloqueio || $impede => 'BLOQUEIO', $dividas->isNotEmpty() => 'EM GARANTIA', default => null,
        };
        $historico = self::historico($p, $l, $daConta, $consolidado);
        $anterior = $historico[1]['nome'] ?? null;
        $quando = $historico[0]['inicio'] ?? null;
        $aviso = $consolidado ? ['titulo' => "Alguém está te oferecendo $este?", 'texto' => ($nome ? "Só $artigo$nome assina a venda. " : '').($anterior ? $anterior.' deixou de ser titular'.($quando ? " em $quando" : '').'.' : '')] : null;
        $area = trim((string) ($i['area'] ?? ''));
        $privativa = preg_match('/privativa\D{0,12}(\d[\d.,]*\s*m(?:²|2)?)/iu', $area, $m) ? $m[1] : null;
        // Os números são persistidos no pedido. Ocultar uma pergunta não renumera as outras.
        $perguntas = [];
        $pergunta = function (int $id, string $texto, string $dica = '', ?string $botao = null, ?string $url = null) use (&$perguntas) {
            $perguntas[$id] = compact('id', 'texto', 'dica', 'botao', 'url');
        };
        if ($consolidado) {
            $pergunta(1, 'Qual é o lance mínimo?', 'Peça o edital e as atas dos leilões.');
        }
        $pergunta(2, 'Tem alguém morando lá?', 'Visite ou pergunte ao síndico.');
        $iptu = $p->dados['iptu'] ?? [];
        $pergunta(3, 'Tem IPTU ou condomínio atrasado?', $leilao ? 'O edital diz quem paga.' : '', 'Tirar certidão de IPTU', self::pedir('certidao-iptu', [
            'prefeitura' => $iptu['prefeitura'] ?? $p->dados['iptu_prefeitura'] ?? ($imovel['cidade'] && $imovel['uf'] ? strtolower($imovel['uf']).':'.Str::slug($imovel['cidade']) : null),
            'inscricao' => $iptu['inscricao'] ?? $p->dados['iptu_inscricao'] ?? null,
        ]));
        $dia = $data?->format('d/m/Y');
        $pergunta(4, 'Mudou algo depois '.($dia ? 'de '.$dia : 'da emissão').'?', 'Só uma matrícula nova mostra.', 'Pedir atualizada', self::pedir('matricula', [
            'uf' => $imovel['uf'], 'municipio' => $imovel['cidade'], 'cartorio' => $p->dados['imovel']['cartorio'] ?? $cartorio[1] ?? null, 'matricula' => preg_replace('/\D/', '', (string) $imovel['matricula']),
        ]));
        // Banco em leilão: quem vende é o leilão do edital, e o aviso do topo já diz quem assina.
        if ($tem('titular_pj') && ! ($leilao && $banco)) {
            $pergunta(5, 'Quem assina pela empresa?', $banco ? 'Peça a procuração de quem vai assinar.' : 'Peça o contrato social e a ata que autorizam a venda.');
        }
        if ($consolidado && ! $leilao) {
            $pergunta(6, 'Os leilões já aconteceram?');
        }
        if ($dividas->isNotEmpty() || $tem('alienacao_fiduciaria')) {
            $pergunta(7, 'A dívida já teve baixa no cartório?');
        }
        if ($bloqueio) {
            $pergunta(8, 'A penhora ou o bloqueio já saiu da matrícula?', $vigentes->map(fn ($a) => self::BLOQUEIOS[$a['onus']] ?? null)->filter()->unique()->map(fn ($tipo) => Str::ucfirst($tipo).' em vigor.')->implode(' '));
        }
        if ($falecido) {
            $pergunta(9, 'Como estão o inventário e a partilha?');
        }
        if ($donos->contains(fn ($d) => filled(data_get($d, 'conjuge.nome')) || filled(data_get($d, 'conjuge.documento')))) {
            $pergunta(10, 'O cônjuge também precisa assinar?');
        }
        if ($tem('venda_apos_constricao')) {
            $pergunta(11, 'O que aconteceu com a venda depois do bloqueio?');
        }
        if ($tem('transmissoes_proximas')) {
            $pergunta(12, 'Por que houve duas vendas em 12 meses?');
        }
        if ($outros->isNotEmpty() || ($tem('onus_sem_cancelamento') && ! $bloqueio && ! $leilao && ! isset($perguntas[7]))) {
            $pergunta(13, 'O que muda com o registro em vigor?', $outros->map(fn ($a) => Str::ucfirst($registro($a)).(filled($a['credor'] ?? null) ? ' em favor de '.$a['credor'] : '').'.')->implode(' '));
        }

        return [
            'titulo' => $titulo, 'aviso' => $aviso, 'placa' => $placa, 'maquete' => ['loja' => 'sala', 'vaga' => 'apartamento'][$tipo] ?? $tipo ?? 'casa',
            'trilha' => filled($numero) ? 'Matrícula '.$numero : 'Matrícula',
            'campos' => collect(['Imóvel' => $i['descricao'] ?? null, 'Endereço' => $imovel['endereco'], ($privativa ? 'Área privativa' : 'Área') => $privativa ?? $area, 'Cartório' => $imovel['cartorio']])->filter()->map(fn ($valor, $rotulo) => compact('rotulo', 'valor'))->values()->all(),
            'como' => $como, 'risco' => $leilao || $bloqueio || $impede, 'quem' => $falecido || $impede ? null : ($nome ?: 'Dono não identificado'),
            'divida' => $dividas->isEmpty() ? ($bloqueio || ! $nome ? null : 'Nenhuma em vigor') : ($dividas->map(fn ($a) => self::reais($a['valor'] ?? null))->filter()->implode(' e ') ?: 'Em vigor'),
            'data' => $dia ?? 'Não encontramos no documento', 'venceu' => $venceu ? 'Venceu em '.$fim->format('d/m/Y') : null,
            'perguntas' => array_values($perguntas), 'historico' => $historico,
        ];
    }

    /** A leitura copia "R$135.000,00" e "R$ 138.790,30" como estão no papel. Na tela, um jeito só. */
    private static function reais(?string $valor): string
    {
        return preg_replace('/^R\$\s*/u', 'R$ ', trim((string) $valor));
    }

    /** "R.-7/28.651" vira "R.7": o número da matrícula já está no topo. */
    private static function codigo(?string $ato): string
    {
        return preg_replace('/^([a-z]+)[.-]+/i', '$1.', Str::before((string) $ato, '/'));
    }

    private static function pedir(string $slug, array $campos): ?string
    {
        if (! DocumentosFicha::vende(DocumentosFicha::buscar($slug))) {
            return null;
        }
        $query = http_build_query(array_filter($campos));

        return MarcaFicha::url("/app/certidoes/$slug/pedir".($query ? '?'.$query : ''));
    }

    /** A API ordena os atos. Cada transmissão encerra o período anterior. */
    private static function historico(FichaPedido $p, array $l, bool $daConta, bool $consolidado): array
    {
        $atos = collect($l['atos']);
        $atuais = collect($l['donos'] ?? []);
        $anteriores = collect($l['donos_anteriores'] ?? []);
        $documentos = $atuais->concat($anteriores)->map(fn ($d) => Documento::normalizar($d['documento'] ?? null))->filter();
        $ids = $daConta && $documentos->isNotEmpty() ? FichaPessoa::where('user_id', $p->user_id)->whereIn('documento', $documentos)->pluck('id', 'documento') : collect();
        $primeira = $atos->firstWhere('tipo', 'transmissao');
        $ultima = $atos->where('tipo', 'transmissao')->last();
        $periodos = [];
        if (! empty($primeira['de']) || ! $primeira) {
            $periodos[] = ['nomes' => $primeira['de'] ?? [], 'atos' => []];
        }
        $chave = fn ($ato) => LeituraMatricula::chaveAto((string) $ato) ?: trim((string) $ato);
        $cancelados = $atos->where('tipo', 'onus')->where('vigente', false)->pluck('ato')->filter()->map($chave);
        foreach ($atos as $a) {
            if ($a['tipo'] === 'baixa' && filled($a['baixa_de'] ?? null) && $cancelados->containsStrict($chave($a['baixa_de']))) {
                continue;
            }
            if ($a['tipo'] === 'transmissao') {
                $periodos[] = ['nomes' => $a['para'] ?? [], 'entrada' => $a, 'atos' => []];
            }
            if (! $periodos) {
                $periodos[] = ['nomes' => [], 'atos' => []];
            }
            $periodos[array_key_last($periodos)]['atos'][] = self::ato($a, $consolidado ? $ultima : null);
        }
        $valores = [];
        $saida = [];
        foreach (array_reverse($periodos) as $k => $periodo) {
            $entrada = $periodo['entrada'] ?? [];
            $inicio = LeituraMatricula::data($entrada['data'] ?? null)?->format('d/m/Y') ?? ($entrada['data'] ?? null);
            $fim = $saida[$k - 1]['inicio'] ?? null;
            $pessoas = $k === 0 ? $atuais : $anteriores->filter(fn ($d) => filled($d['ato'] ?? null) && $chave($d['ato']) === $chave($saida[$k - 1]['ato'] ?? null));
            $nomes = $periodo['nomes'];
            if ($k === 0 || ! $nomes) {
                $nomes = $pessoas->map(fn ($d) => LaudoImovel::nome($d['nome'] ?? null))->filter()->values()->all();
            }
            $nome = implode(' e ', $nomes);
            $links = [];
            foreach ($pessoas as $pessoa) {
                $id = $ids->get(Documento::normalizar($pessoa['documento'] ?? null));
                $quem = LaudoImovel::nome($pessoa['nome'] ?? null);
                if ($id && in_array($quem, $nomes, true)) {
                    $links[] = ['nome' => $quem, 'url' => MarcaFicha::url('/app/pessoas/'.$id)];
                }
            }
            $valor = self::reais($entrada['valor'] ?? null) ?: null;
            if (preg_match('/^R\$ ([\d.]+(?:,\d{1,2})?)$/u', (string) $valor, $m)) {
                $valores[$k] = (float) str_replace(['.', ','], ['', '.'], $m[1]);
            }
            $saida[] = ['nome' => $nome, 'links' => $links, 'inicio' => $inicio, 'ato' => $entrada['ato'] ?? null,
                'periodo' => $k === 0 ? ($nome ? 'Dono atual'.($inicio ? " desde $inicio" : '') : '') : Str::ucfirst(trim(($inicio ? "De $inicio " : '').($fim ? "até $fim" : ''))),
                'valor' => $valor, 'rotulo' => ($entrada['titulo'] ?? null) === 'Compra e venda' && ! ($consolidado && ! $k) ? 'Comprou por' : 'Valor no registro',
                'atos' => array_reverse($periodo['atos'])];
        }
        if (count($valores) >= 2 && ($max = max($valores)) > 0) {
            foreach ($valores as $k => $valor) {
                $saida[$k]['barra'] = round(58 * $valor / $max, 2).'%';
            }
        }

        return $saida;
    }

    private static function ato(array $a, ?array $consolidacao): array
    {
        $tipo = $a['onus'] ?? '';
        $credor = $a['credor'] ?? '';
        $de = implode(' e ', $a['de'] ?? []);
        $etiqueta = null;
        if ($a['tipo'] === 'transmissao') {
            $frase = match (true) {
                $a === $consolidacao => 'Ficou com o imóvel porque a dívida não foi paga',
                ($a['titulo'] ?? '') === 'Compra e venda' => 'Comprou'.($de ? " de $de" : ' o imóvel'),
                default => ['Doação' => 'Recebeu o imóvel em doação', 'Herança/partilha' => 'Recebeu o imóvel por herança ou partilha', 'Arrematação' => 'Comprou em leilão'][$a['titulo'] ?? ''] ?? 'Passou a ser dono do imóvel',
            };
            $explica = 'O imóvel passou para '.(implode(' e ', $a['para'] ?? []) ?: 'o novo dono').'.';
        } elseif ($a['tipo'] === 'baixa') {
            $frase = 'O cartório cancelou um registro';
            $explica = 'O registro '.(self::codigo($a['baixa_de'] ?? null) ?: 'anterior').' deixou de valer.';
        } else {
            $leilao = self::leilao($a);
            $frase = match (true) {
                $leilao && ($a['vigente'] ?? false) => 'Só pode vender em leilão público',
                $leilao => 'A venda exigia leilão público',
                in_array($tipo, self::GARANTIAS, true) => 'Deu o imóvel em garantia'.(filled($a['valor'] ?? null) ? ' de '.self::reais($a['valor']) : ''),
                $tipo === 'compromisso_compra_venda' => 'Prometeu vender o imóvel'.($credor ? " a $credor" : ''),
                default => 'O cartório registrou '.(self::BLOQUEIOS[$tipo] ?? self::REGISTROS[$tipo] ?? 'outra condição').($credor ? " em favor de $credor" : ''),
            };
            $naoPaga = $tipo === 'alienacao_fiduciaria' && filled($a['baixa_ato'] ?? null) && $a['baixa_ato'] === ($consolidacao['ato'] ?? null);
            $etiqueta = ($a['vigente'] ?? false) ? 'Em vigor' : ($naoPaga ? 'Não paga' : 'Cancelada');
            $explica = ($a['vigente'] ?? false) ? ($leilao ? 'Se ninguém comprar nos leilões, a venda direta pode ser liberada, e isso aparece na matrícula.' : 'Não encontramos o cancelamento deste registro.'.($credor ? " Em favor de $credor." : ''))
                : ($naoPaga ? 'O credor ficou com o imóvel' : 'O registro deixou de valer').(filled($a['baixa_em'] ?? null) ? ' em '.$a['baixa_em'] : '').(filled($a['baixa_ato'] ?? null) ? ' no ato '.self::codigo($a['baixa_ato']) : '').'.';
        }

        return [
            'codigo' => self::codigo($a['ato'] ?? null),
            'data' => LeituraMatricula::data($a['data'] ?? null)?->format('d/m/Y') ?? ($a['data'] ?? null),
            'trecho' => $a['trecho'] ?? null,
        ] + compact('frase', 'etiqueta', 'explica');
    }
}
