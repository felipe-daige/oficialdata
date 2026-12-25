<?php

namespace App\Support\Reports;

use App\Models\Processo;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\Semaforo;
use App\Services\Relatorios\SemaforoImovel;
use App\Support\Monitoramento\TribunalCnj;

/**
 * PDF da Ficha em formato de laudo, escrito para quem compra ou para o corretor, que não são do direito:
 * a resposta na primeira página, cada ponto achado com o que significa e o que fazer, e o que conferimos
 * em perguntas de quem compra. Só lê os dados que o relatório já monta. A cor é sempre a do semáforo oficial
 * (`Semaforo` por fonte, `SemaforoImovel` no todo): aqui não mora régua própria, e fonte que não respondeu nunca
 * vira "Nada consta". Única troca: o amarelo de um achado que consta sai vermelho, com o selo "Consta" (cor
 * `consta`), e o laranja fica para a dúvida; o sinal da capa não muda.
 *
 * Nunca "imóvel livre" nem "pode comprar": o verde diz o que foi consultado e manda conferir a lista.
 */
final class LaudoImovel
{
    /** Cores de cada estado: bolinha, fundo, borda e texto. */
    public const CORES = [
        'verde' => ['ponto' => '#16A34A', 'fundo' => '#E7F6EC', 'borda' => '#B7E2C4', 'texto' => '#14532D', 'rotulo' => 'Nada encontrado'],
        'amarelo' => ['ponto' => '#D97706', 'fundo' => '#FEF3C7', 'borda' => '#F3D489', 'texto' => '#78350F', 'rotulo' => 'Atenção'],
        // Achado que consta (certidão positiva, ônus, débito) e não trava a compra: vermelho, com o selo "Consta".
        // Pesa como amarelo no sinal; laranja fica para a dúvida (não conferiu, não saiu). Felipe, 15/12/2026.
        'consta' => ['ponto' => '#DC2626', 'fundo' => '#FDE8E8', 'borda' => '#F4B4B4', 'texto' => '#7F1D1D', 'rotulo' => 'Consta'],
        'vermelho' => ['ponto' => '#DC2626', 'fundo' => '#FDE8E8', 'borda' => '#F4B4B4', 'texto' => '#7F1D1D', 'rotulo' => 'Grave'],
        'cinza' => ['ponto' => '#94A3B8', 'fundo' => '#F1F5F9', 'borda' => '#D9E0E8', 'texto' => '#334155', 'rotulo' => 'Sem resposta'],
        // Achado que não pesa no sinal (servidão, imóvel em nome da pessoa): só para saber.
        'info' => ['ponto' => '#2563EB', 'fundo' => '#EAF1FE', 'borda' => '#C5D8FB', 'texto' => '#1E3A8A', 'rotulo' => 'Para saber'],
    ];

    /** O que cada tipo de certidão positiva quer dizer e o que pedir. [título, nome curto, significa, fazer] */
    private const POR_GRUPO = [
        'protesto' => ['Protesto em cartório', 'protesto', 'Uma dívida não paga foi registrada em cartório.', 'Peça o comprovante de quitação ou a carta de anuência antes de pagar o sinal.'],
        'processos' => ['Parte num processo', 'processo', 'Se for uma cobrança contra essa pessoa, o credor pode pedir a penhora do imóvel.', 'Peça a certidão do processo e mostre a um advogado.'],
        'tj_civel' => ['Parte num processo cível', 'processo', 'Se for uma cobrança contra essa pessoa, o credor pode pedir a penhora do imóvel.', 'Peça a certidão do processo e mostre a um advogado.'],
        'judicial_federal' => ['Parte num processo federal', 'processo', 'Se for uma cobrança contra essa pessoa, o credor pode pedir a penhora do imóvel.', 'Peça a certidão do processo e mostre a um advogado.'],
        'trabalhista' => ['Apontamento na Justiça do Trabalho', 'Justiça do Trabalho', 'Há processo ou dívida trabalhista, e a cobrança pode chegar aos bens da pessoa.', 'Peça a certidão trabalhista atualizada ou o comprovante do acordo.'],
        'divida' => ['Dívida com a União', 'dívida com a União', 'A cobrança do governo pode chegar aos bens da pessoa.', 'Peça a certidão de regularidade ou o parcelamento em dia.'],
        'fiscal' => ['Certidão de impostos com débito', 'impostos', 'Consta débito de imposto em nome dessa pessoa.', 'Peça a certidão negativa ou a positiva com efeito de negativa.'],
        'tj_criminal' => ['Certidão criminal positiva', 'processo criminal', 'Dependendo do processo, a Justiça pode bloquear os bens da pessoa.', 'Leve este relatório a um advogado antes de seguir.'],
        'tj_falencia' => ['Falência ou recuperação judicial', 'falência', 'A venda feita por quem está nessa situação pode ser desfeita.', 'Não pague sinal sem a orientação de um advogado.'],
        'sancao' => ['Nome em lista de sanções', 'lista de sanções', 'O nome aparece numa lista oficial de punições ou restrições.', 'Leve este relatório a um advogado antes de seguir.'],
        'cadastral' => ['Cadastro irregular na Receita', 'cadastro irregular', 'O CPF ou CNPJ não está regular, e isso pode travar a escritura.', 'Peça a regularização antes de pagar o sinal.'],
    ];

    /** Ícone de cada tipo de certidão (nomes de ficha.partials.icone). */
    private const ICONE_GRUPO = [
        'protesto' => 'recibo', 'processos' => 'balanca', 'tj_civel' => 'balanca', 'judicial_federal' => 'balanca', 'trabalhista' => 'balanca',
        'divida' => 'dinheiro', 'fiscal' => 'dinheiro', 'tj_criminal' => 'triangulo', 'tj_falencia' => 'triangulo', 'sancao' => 'triangulo', 'cadastral' => 'perfil',
    ];

    /** O que cada ônus da matrícula quer dizer e o que pedir. [significa, fazer] */
    private const POR_ONUS = [
        'penhora' => ['O imóvel garante uma dívida num processo e pode ir a leilão.', 'Só siga com a baixa da penhora registrada na matrícula.'],
        'arresto' => ['O imóvel foi bloqueado num processo para garantir uma dívida.', 'Só siga com a baixa registrada na matrícula.'],
        'sequestro' => ['A Justiça bloqueou o imóvel num processo.', 'Não siga sem a orientação de um advogado.'],
        'indisponibilidade' => ['Há uma ordem que bloqueia este imóvel.', 'Não siga até o bloqueio ser cancelado na matrícula.'],
        'inalienabilidade' => ['Uma cláusula proíbe vender o imóvel.', 'Fale com um advogado: em geral, só a Justiça libera.'],
        'compromisso_compra_venda' => ['O imóvel já foi prometido a outra pessoa, com registro.', 'Não siga sem o cancelamento registrado na matrícula.'],
        'hipoteca' => ['O imóvel garante uma dívida com banco ou credor.', 'O credor precisa dar a quitação, e o cartório, cancelar a hipoteca na matrícula.'],
        'alienacao_fiduciaria' => ['O imóvel ainda é garantia de um financiamento.', 'O banco precisa dar a quitação; combine isso antes de pagar o sinal.'],
        'usufruto' => ['Outra pessoa tem o direito de usar o imóvel, e esse direito continua depois da venda.', 'Se você quer usar o imóvel, peça que quem tem o usufruto renuncie na escritura.'],
    ];

    /** @return array{string, string} Significado do registro e próxima providência. */
    public static function orientacaoOnus(string $tipo): array
    {
        return self::POR_ONUS[$tipo] ?? ['É um registro que acompanha o imóvel.', 'Pergunte ao cartório ou a um advogado o que muda para você.'];
    }

    private const IPTU = 'cnd_imovel_municipal';

    /** Palavras do relatório, para quem não é do direito. */
    public const GLOSSARIO = [
        ['Matrícula', 'A "certidão de nascimento" do imóvel no cartório: dono, vendas, dívidas e bloqueios.'],
        ['Ônus', 'Qualquer registro que limita o imóvel, como penhora, hipoteca ou bloqueio.'],
        ['Penhora', 'O imóvel separado num processo para pagar uma dívida; pode ir a leilão.'],
        ['Protesto', 'Dívida não paga registrada em cartório.'],
        ['Certidão negativa', 'Documento que diz que nada consta. "Positiva" quer dizer que achou algo.'],
        ['Escritura', 'O contrato de compra feito no cartório de notas. Depois, ela é registrada na matrícula.'],
    ];

    /** Gatilhos do semáforo que os pontos já explicam com os dados de cada seção. */
    private const COBERTOS = '/pontos de atenção|alto risco|não confere com o dono|não foi informado como vendedor|não foi informado no pedido|Não foi possível conferir o vendedor|Não foi possível conferir o dono informado|em vigor|terminou, mas a penhora|^Prefeitura|a fonte não respondeu|ler a matrícula|leitura automática|já existia quando o imóvel foi transmitido/u';

    /** "MARIA DA SILVA" vira "Maria da Silva"; nome que já vem com minúsculas fica como veio. */
    public static function nome(?string $nome): string
    {
        $nome = trim((string) $nome);
        if ($nome === '' || mb_strtoupper($nome) !== $nome) {
            return $nome;
        }
        $partes = preg_split('/\s+/u', $nome) ?: [];

        return implode(' ', array_map(function (string $p, int $i) use ($partes) {
            // Sigla depois do hífen fica sigla: "Fundo de Arrendamento Residencial - FAR".
            if (in_array($p, ['LTDA', 'ME', 'EPP', 'EIRELI', 'S.A.', 'S/A', 'SA', 'CIA'], true) || ($i > 0 && $partes[$i - 1] === '-' && mb_strlen($p) <= 5)) {
                return $p;
            }
            $p = mb_strtolower($p);

            return $i > 0 && in_array($p, ['da', 'de', 'do', 'das', 'dos', 'e'], true) ? $p : mb_convert_case($p, MB_CASE_TITLE);
        }, $partes, array_keys($partes)));
    }

    /**
     * Cada ponto achado, do mais grave ao que é só para saber.
     *
     * @return list<array{cor: string, titulo: string, detalhe: string|list<string>|null, significa: ?string, fazer: ?string, icone: string}>
     */
    public static function pontos(array $d, bool $anunciar = false): array
    {
        $pontos = [];
        $ponto = function (string $cor, string $icone, string $titulo, string|array|null $detalhe, ?string $significa, ?string $fazer) use (&$pontos) {
            $pontos[] = compact('cor', 'titulo', 'detalhe', 'significa', 'fazer', 'icone');
        };
        $gatilhos = (array) ($d['semaforo']['gatilhos'] ?? []);

        // Quem vende confere com a matrícula?
        foreach ((array) ($d['conferencia']['vendedores'] ?? []) as $v) {
            $nome = self::nome($v['nome'] ?? '') ?: ($anunciar ? 'O dono informado' : 'O vendedor informado');
            match ($v['resultado'] ?? '') {
                'nao_confere' => $ponto('vermelho', 'perfil', ($anunciar ? 'O dono informado' : 'Quem vende').' não aparece na matrícula', $nome,
                    'Só o dono, ou um procurador dele, pode vender o imóvel.', 'Confira o documento e negocie só com quem é dono.'),
                'nao_verificavel' => $ponto('amarelo', 'perfil', 'Não deu para conferir quem '.($anunciar ? 'é o dono' : 'vende'), $nome,
                    'Não achamos na matrícula um CPF, CNPJ ou nome que confirme quem é o dono.', 'Peça um documento que ligue essa pessoa ao imóvel, como a escritura de compra.'),
                default => null,
            };
        }
        foreach ((array) ($d['conferencia']['nao_informados'] ?? []) as $o) {
            $ponto('amarelo', 'equipe', 'Há outro dono, que não foi informado', self::nome($o['nome'] ?? '') ?: null,
                'Na venda, todos os donos precisam assinar.', 'Inclua essa pessoa na negociação.');
        }

        // Ônus da matrícula, ou a leitura que não saiu.
        $leitura = $d['leituraDados'] ?? null;
        if ($leitura === null) {
            $ponto('cinza', 'documento', 'Não conseguimos ler a matrícula', null,
                'Sem a leitura, não sabemos se há penhora, hipoteca ou bloqueio.', 'Confira o PDF do cartório, anexo no fim deste relatório.');
        }
        $encerrados = [];
        foreach ((array) ($d['processosOnus'] ?? []) as $p) {
            if (($p['situacao'] ?? null) === 'arquivado' && ($p['consultado'] ?? false) === true) {
                $encerrados[] = preg_replace('/\D/', '', (string) ($p['numero'] ?? ''));
            }
        }
        foreach ((array) ($leitura['onus_vigentes'] ?? []) as $o) {
            $tipo = (string) ($o['tipo'] ?? '');
            [$significa, $fazer] = self::orientacaoOnus($tipo);
            if ($tipo === 'penhora' && in_array(preg_replace('/\D/', '', (string) ($o['processo'] ?? '')), $encerrados, true)) {
                [$significa, $fazer] = ['O processo terminou, mas a penhora continua registrada no imóvel.', 'Peça a baixa da penhora no cartório antes da escritura.'];
            }
            $ponto(self::corDoOnus($tipo), 'cadeado', (LeituraMatricula::TIPOS_ONUS[$tipo] ?? 'Registro').' na matrícula',
                self::emLinhas(array_filter([filled($o['credor'] ?? null) ? self::nome($o['credor']) : null,
                    implode(' · ', array_filter([TextoPdf::dinheiro($o['valor'] ?? null), filled($o['ato'] ?? null) ? TextoPdf::junto('Ato '.$o['ato']) : null]))])), $significa, $fazer);
        }

        // Certidões de quem vende e de quem mais a matrícula mostrou. A cor é a do semáforo, fonte por fonte.
        foreach ([...(array) ($d['vendedores'] ?? []), ...(array) ($d['achadosMatricula'] ?? [])] as $p) {
            $nome = self::nome($p['nome'] ?? '') ?: (string) ($p['documento'] ?? '');
            foreach ((array) ($p['linhas'] ?? []) as $l) {
                if (! Semaforo::apontamento((string) ($l['grupo'] ?? ''), (string) ($l['situacao'] ?? ''))) {
                    continue;
                }
                $grupo = self::grupoDaLinha($l);
                if ($l['situacao'] === LeitorResultados::INDETERMINADA) {
                    $ponto('amarelo', 'documento', 'Certidão de impostos não saiu pela internet', self::emLinhas([$nome, self::fonte((string) ($l['rotulo'] ?? ''))]),
                        'O órgão não emitiu a certidão. Não quer dizer que há dívida.', 'Peça a certidão a essa pessoa, tirada direto no órgão.');

                    continue;
                }
                [$titulo, , $significa, $fazer] = self::POR_GRUPO[$grupo];
                $resultado = self::resultado($l, (array) ($p['processos'] ?? []));
                if ($grupo === 'processos' && preg_match('/^(\d+)\D/u', $resultado, $m) === 1 && (int) $m[1] > 1) {
                    $titulo = 'Parte em '.$resultado;
                }
                $ponto(self::corDaLinha($l), self::ICONE_GRUPO[$grupo] ?? 'documento', $titulo,
                    self::emLinhas([$nome, self::fonte((string) ($l['rotulo'] ?? '')).($resultado === 'Consta' || $grupo === 'processos' ? '' : ': '.$resultado)]), $significa, $fazer);
            }
        }

        // Donos anteriores com ação de antes da venda.
        foreach ((array) ($d['donos'] ?? []) as $dono) {
            if (($dono['acao_anterior'] ?? []) !== []) {
                $ponto('consta', 'historico', 'Processo contra dono anterior', self::nome($dono['nome'] ?? '') ?: null,
                    'O processo já existia quando essa pessoa vendeu. O credor pode pedir para desfazer aquela venda.', 'Mostre o processo a um advogado.');
            }
        }

        // Prefeitura. Fora do IPTU, a cor vem do gatilho: o que não acendeu o sinal é só para saber.
        foreach ((array) ($d['prefeitura'] ?? []) as $pf) {
            $situacao = (string) ($pf['situacao'] ?? '');
            $rotulo = (string) ($pf['rotulo'] ?? $pf['chave']);
            if (($pf['chave'] ?? '') === self::IPTU) {
                match ($situacao) {
                    LeitorResultados::POSITIVA => $ponto('consta', 'predio', 'Há débito de IPTU do imóvel', null,
                        'A dívida de IPTU acompanha o imóvel e passa para quem compra.', 'Exija a quitação antes da escritura.'),
                    SemaforoImovel::IPTU_NAO_ENCONTRADA => $ponto('amarelo', 'predio', 'A prefeitura não achou a inscrição do IPTU', null,
                        'Sem a inscrição certa, não dá para saber se há débito.', 'Confira o número no carnê do IPTU e consulte de novo.'),
                    default => null,
                };
            } elseif ($situacao === LeitorResultados::POSITIVA) {
                $cor = self::corDaPrefeitura($pf, $gatilhos);
                $ponto($cor, 'predio', $rotulo.': consta na prefeitura', ($pf['status_texto'] ?? '') ?: null,
                    $cor === 'info' ? 'É uma informação da prefeitura sobre o imóvel.' : 'A prefeitura aponta uma restrição no imóvel.',
                    $cor === 'info' ? null : 'Pergunte à prefeitura o que essa restrição impede.');
            }
        }

        // CIB × matrícula (22/12/2026): cada acerto com onde ir e o que levar.
        $textosCib = array_column((array) ($d['conferenciaCib']['itens'] ?? []), 'texto');
        foreach ((array) ($d['conferenciaCib']['itens'] ?? []) as $c) {
            if (($c['cor'] ?? null) !== 'amarelo') {
                continue;
            }
            $acao = (array) ($c['acao'] ?? []);
            $ponto('amarelo', $c['chave'] === 'endereco' ? 'mapa' : 'casa', (string) ($c['achado'] ?? $c['rotulo']),
                self::emLinhas(array_filter([filled($c['cib'] ?? null) ? 'Prefeitura: '.$c['cib'] : null, filled($c['cartorio'] ?? null) ? 'Matrícula: '.$c['cartorio'] : null])),
                (string) $c['texto'],
                // Sigla ("CND de obra") fica em maiúscula; o resto do item entra em minúscula no meio da frase.
                $acao === [] ? null : $acao['titulo'].' em '.$acao['onde'].'. Leve: '.self::lista(array_map(fn ($x) => preg_match('/^\p{Lu}\p{Lu}/u', $x) ? $x : mb_strtolower(mb_substr($x, 0, 1)).mb_substr($x, 1), (array) $acao['leve'])).'.');
        }

        // O que o semáforo achou e as seções acima não explicam (alertas da leitura, campos em branco).
        foreach ($gatilhos as $g) {
            if (preg_match(self::COBERTOS, (string) ($g['texto'] ?? '')) !== 1 && ! in_array($g['texto'] ?? null, $textosCib, true)) {
                $ponto($g['cor'] === 'vermelho' ? 'vermelho' : 'amarelo', 'alerta', rtrim((string) $g['texto'], '.'), null, null,
                    'Confira esse trecho no PDF do cartório, anexo no fim deste relatório.');
            }
        }

        // Fontes que não responderam, num ponto só.
        $sem = self::semResposta($d);
        if ($sem !== []) {
            $ponto('cinza', 'relogio', count($sem) === 1 ? '1 consulta não respondeu' : count($sem).' consultas não responderam', self::porPessoa($sem),
                'O órgão não deu resultado. Não quer dizer que está tudo certo.', 'Peça essas certidões '.($anunciar ? 'ao dono' : 'ao vendedor').' ou consulte de novo mais tarde.');
        }

        $ordem = ['vermelho' => 0, 'consta' => 1, 'amarelo' => 2, 'cinza' => 3, 'info' => 4];
        usort($pontos, fn ($a, $b) => $ordem[$a['cor']] <=> $ordem[$b['cor']]);

        return $pontos;
    }

    /**
     * O sinal: cor, rótulo, a frase grande e a de apoio.
     *
     * @param  list<array{cor: string}>  $pontos
     * @return array{cor: string, rotulo: string, titulo: string, frase: string}
     */
    public static function sinal(array $semaforo, array $pontos, bool $anunciar = false, bool $regular = false): array
    {
        $cor = in_array($semaforo['cor'] ?? '', ['verde', 'amarelo', 'vermelho'], true) ? $semaforo['cor'] : 'amarelo';
        $conta = array_count_values(array_column($pontos, 'cor')) + ['vermelho' => 0, 'consta' => 0, 'amarelo' => 0, 'cinza' => 0];
        $resolver = $conta['vermelho'] + $conta['consta'] + $conta['amarelo'];
        $quando = $regular ? 'para deixar o imóvel em ordem' : ($anunciar ? 'antes de anunciar' : 'antes de assinar');
        $confirmar = $conta['cinza'] > 0 ? ' Há mais '.$conta['cinza'].' para confirmar.' : '';

        // Meu imóvel está regular? (22/12/2026): quem lê é o dono, e o verde nunca diz "regular".
        [$titulo, $frase] = $regular ? match (true) {
            $cor === 'verde' => ['Em ordem nas bases consultadas.', SemaforoImovel::TEXTO_VERDE_REGULAR],
            $cor === 'vermelho' => [self::contar($resolver, 'pendência', 'pendências').' para resolver, '.self::contar($conta['vermelho'], 'grave', 'graves').'.',
                'Leve este relatório a um advogado antes de vender, financiar ou doar o imóvel.'.$confirmar],
            $resolver > 0 => [self::contar($resolver, 'acerto', 'acertos').' '.$quando.'.', 'Veja abaixo onde ir e o que levar em cada um.'.$confirmar],
            default => [self::contar($conta['cinza'], 'ponto', 'pontos').' para confirmar.', 'O que respondeu não mostrou pendência. Veja abaixo o que faltou.'],
        } : match (true) {
            $cor === 'verde' => ['Nada encontrado nas bases consultadas.', $anunciar
                ? 'Não achamos impedimento nas bases consultadas nem na leitura da matrícula. Confira a lista antes de anunciar.'
                : 'Não achamos impedimento nas bases consultadas nem na leitura da matrícula. Confira a lista antes de assinar.'],
            $cor === 'vermelho' => [$resolver === $conta['vermelho']
                ? self::contar($resolver, 'ponto grave', 'pontos graves').' para resolver.'
                : self::contar($resolver, 'ponto', 'pontos').' para resolver, '.self::contar($conta['vermelho'], 'grave', 'graves').'.',
                'Leve este relatório a um advogado antes de pagar sinal ou assinar.'.$confirmar],
            $resolver > 0 => [self::contar($resolver, 'ponto', 'pontos').' para resolver '.$quando.'.', 'Veja abaixo o que pedir em cada um.'.$confirmar],
            default => [self::contar($conta['cinza'], 'ponto', 'pontos').' para confirmar '.$quando.'.', 'O que respondeu não mostrou problema. Veja abaixo o que faltou.'],
        };

        return ['cor' => $cor, 'rotulo' => $cor === 'verde' ? ($regular ? 'Em ordem' : 'Sem apontamentos') : self::CORES[$cor]['rotulo'], 'titulo' => $titulo, 'frase' => $frase];
    }

    /**
     * "O que conferimos", nas perguntas de quem compra.
     *
     * @return list<array{pergunta: string, resposta: string, cor: string, icone: string}>
     */
    public static function quadros(array $d, bool $anunciar = false): array
    {
        $quadros = [];
        $q = function (string $icone, string $pergunta, array $resposta) use (&$quadros) {
            $quadros[] = ['icone' => $icone, 'pergunta' => $pergunta, 'cor' => $resposta[0], 'resposta' => $resposta[1]];
        };

        $resultados = array_column((array) ($d['conferencia']['vendedores'] ?? []), 'resultado');
        $q('perfil', $anunciar ? 'O dono confere com a matrícula?' : 'Quem vende é o dono?', match (true) {
            in_array('nao_confere', $resultados, true) => ['vermelho', 'Não confere'],
            ($d['conferencia']['nao_informados'] ?? []) !== [] => ['amarelo', 'Falta outro dono'],
            in_array('nao_verificavel', $resultados, true) => ['amarelo', 'Não deu para conferir'],
            $resultados === [] => ['cinza', 'Sem conferência'],
            default => ['verde', 'Sim, confere'],
        });

        $leitura = $d['leituraDados'] ?? null;
        $q('documento', 'A matrícula tem penhora ou dívida?', self::respostaDosOnus($leitura));

        // Meu imóvel está regular?: no lugar das certidões das pessoas, o CIB comparado com a matrícula.
        if (($d['modo'] ?? null) === 'regular') {
            $cib = array_column((array) ($d['conferenciaCib']['itens'] ?? []), null, 'chave');
            $resposta = fn (?array $item, string $sim) => match ($item['cor'] ?? null) {
                'verde' => ['verde', $sim],
                'amarelo' => ['amarelo', (string) ($item['achado'] ?? 'Há diferença')],
                null => ['cinza', 'Faltou resposta'],
                default => ['cinza', 'Sem dado para comparar'],
            };
            $q('casa', 'O imóvel tem CIB?', $resposta($cib['cib'] ?? null, 'Sim, ativo'));
            $q('mapa', 'O endereço bate com a matrícula?', $resposta($cib['endereco'] ?? null, 'Sim, confere'));
            $q('predio', 'A área bate com a matrícula?', $resposta($cib['area_construida'] ?? null, 'Sim, confere'));
        }

        // Quem vende e quem mais a matrícula mostrou: todos assinam a venda.
        $pessoas = [...(array) ($d['vendedores'] ?? []), ...(array) ($d['achadosMatricula'] ?? [])];
        $linhas = array_merge(...array_map(fn ($p) => array_values((array) ($p['linhas'] ?? [])), $pessoas), ...[[]]);
        if (($d['modo'] ?? null) !== 'regular') {
            $q('balanca', $anunciar ? 'O dono tem dívidas ou processos?' : 'Quem vende tem dívidas ou processos?', self::respostaDasLinhas($linhas));
        }

        if (! $anunciar) {
            $donos = (array) ($d['donos'] ?? []);
            $linhas = array_merge(...array_map(fn ($p) => array_values((array) ($p['linhas'] ?? [])), $donos), ...[[]]);
            $q('historico', 'Os donos anteriores têm processos?', match (true) {
                array_filter($donos, fn ($x) => ($x['acao_anterior'] ?? []) !== []) !== [] => ['consta', 'Sim, de antes da venda'],
                $leitura === null => ['cinza', 'Sem a leitura, não sabemos'],
                in_array(LeitorResultados::NAO_RESPONDEU, array_column($linhas, 'situacao'), true) => ['cinza', 'Faltou resposta'],
                array_filter($donos, fn ($x) => ($x['processos'] ?? []) !== []) !== [] => ['info', 'Sim, veja nos detalhes'],
                ($d['donosSemDocumento'] ?? []) !== [] => ['cinza', 'Falta o CPF de '.count($d['donosSemDocumento'])],
                $donos === [] => ['info', 'Sem venda nos últimos anos'],
                default => ['verde', 'Nada consta'],
            });
        }

        $iptu = collect((array) ($d['prefeitura'] ?? []))->firstWhere('chave', self::IPTU)['situacao'] ?? null;
        $q('predio', 'O IPTU está em dia?', match ($iptu) {
            null => ['cinza', 'Não consultamos'],
            LeitorResultados::NEGATIVA => ['verde', 'Sim, sem débitos'],
            LeitorResultados::POSITIVA => ['consta', 'Não, consta débito'],
            SemaforoImovel::IPTU_NAO_ENCONTRADA => ['amarelo', 'Inscrição não encontrada'],
            default => ['cinza', 'Faltou resposta'],
        });

        $sem = count(self::semResposta($d));
        $q('lupa-lista', 'Todas as consultas responderam?', $sem === 0 ? ['verde', 'Sim'] : ['cinza', 'Não, '.$sem.' sem resposta']);

        return $quadros;
    }

    /**
     * O laudo para a tela, com os mesmos textos e cores do PDF: o sinal, as perguntas, os pontos e a lista do que pedir.
     *
     * @param  array<string, mixed>  $d  o payload de MontarRelatorioImovel::dados()
     * @return array{sinal: array<string, string>, perguntas: list<array<string, string>>, pontos: list<array<string, mixed>>, lista: list<array<string, mixed>>, imovel: array<string, ?string>}
     */
    public static function tela(array $d, bool $anunciar = false): array
    {
        $terra = $d['terra'] ?? null;
        $pontos = $terra === null ? self::pontos($d, $anunciar) : array_map(
            fn ($g) => ['cor' => $g['cor'], 'icone' => 'mapa', 'titulo' => $g['texto'], 'detalhe' => []],
            $d['semaforo']['gatilhos'],
        );
        $lido = (array) ($d['leituraDados']['imovel'] ?? []);
        $sinal = self::sinal((array) $d['semaforo'], $pontos, $anunciar, ($d['modo'] ?? null) === 'regular');
        if ($terra !== null && $d['semaforo']['texto'] !== null) {
            $sinal['frase'] = $d['semaforo']['texto'];
        } elseif ($sinal['cor'] === 'vermelho' && in_array($d['modo'] ?? null, ComposicaoImovel::MODOS_COM_PROPRIETARIOS, true)) {
            $sinal['frase'] = $d['modo'] === 'arrendar'
                ? 'Confira os apontamentos antes de assinar o contrato de arrendamento.'
                : 'Confira os apontamentos antes de aceitar o imóvel como garantia.';
        }

        return [
            'sinal' => $sinal,
            'perguntas' => $terra['perguntas'] ?? self::quadros($d, $anunciar),
            'pontos' => array_map(fn (array $p) => ['detalhe' => array_values(array_filter((array) $p['detalhe']))] + $p, $pontos),
            'lista' => array_map(self::itemDaLista(...), (array) ($d['checklist'] ?? [])),
            'imovel' => array_map(fn ($v) => filled($v) && is_scalar($v) ? (string) $v : null, array_intersect_key($lido, array_flip(['matricula', 'cartorio', 'endereco', 'descricao', 'area']))
                + ['matricula' => null, 'cartorio' => null, 'endereco' => null, 'descricao' => null, 'area' => null]),
        ];
    }

    public static function trechoTerra(string $trecho): string
    {
        return preg_replace_callback('/(?<![\\dA-Z])(?:\\d{3}\\.?\\d{3}\\.?\\d{3}-?\\d{2}|[A-Z0-9]{2}\\.?[A-Z0-9]{3}\\.?[A-Z0-9]{3}\\/?[A-Z0-9]{4}-?\\d{2})(?![\\dA-Z])/i',
            fn ($m) => \App\Support\Documento::valido($m[0]) ? (\App\Support\Documento::formatar($m[0]) ?? $m[0]) : $m[0], $trecho) ?? $trecho;
    }

    /** Projeta longitude e latitude na mesma escala para o contorno do CAR e o recorte das manchas. */
    public static function desenhoTerra(?array $mapa): ?string
    {
        $anel = (array) ($mapa['contorno'] ?? []);
        if (count($anel) < 4) {
            return null;
        }

        $x = array_column($anel, 0);
        $y = array_column($anel, 1);
        $oeste = min($x);
        $norte = max($y);
        $longitude = cos(deg2rad(($norte + min($y)) / 2));
        $largura = (max($x) - $oeste) * $longitude;
        $altura = $norte - min($y);
        if ($largura <= 0 || $altura <= 0) {
            return null;
        }

        $escala = min(464 / $largura, 208 / $altura);
        $margemX = (480 - $largura * $escala) / 2;
        $margemY = (224 - $altura * $escala) / 2;
        $projetar = fn (array $pontos) => implode(' ', array_map(fn ($p) => sprintf('%.2F,%.2F',
            $margemX + ($p[0] - $oeste) * $longitude * $escala,
            $margemY + ($norte - $p[1]) * $escala,
        ), $pontos));

        $contorno = $projetar($anel);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="480" height="224" viewBox="0 0 480 224">'
            .'<defs><clipPath id="car"><polygon points="'.$contorno.'"/></clipPath></defs>'
            .'<polygon points="'.$contorno.'" fill="#e7f6ec"/>'
            .'<g clip-path="url(#car)" fill="#d97706" fill-opacity=".6">';
        foreach ($mapa['manchas'] ?? [] as $mancha) {
            $svg .= '<polygon points="'.$projetar($mancha).'"/>';
        }
        $svg .= '</g><polygon points="'.$contorno.'" fill="none" stroke="#166534" stroke-width="2"/></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** A cor da bolinha de uma linha de fonte, pela régua do semáforo. Positiva fora do risco é só para saber. */
    public static function corDaLinha(array $l): string
    {
        $situacao = (string) ($l['situacao'] ?? '');
        if (Semaforo::apontamento((string) ($l['grupo'] ?? ''), $situacao)) {
            $cor = (new Semaforo)->avaliar([$l])['cor'];

            return $cor === 'amarelo' && $situacao === LeitorResultados::POSITIVA ? 'consta' : $cor;
        }

        return match ($situacao) {
            LeitorResultados::NEGATIVA => 'verde',
            LeitorResultados::POSITIVA => 'info',
            default => 'cinza',
        };
    }

    /** A bolinha de uma consulta da prefeitura. Fora do IPTU, positiva que não acendeu o sinal é só para saber. */
    public static function corDaPrefeitura(array $pf, array $gatilhos): string
    {
        $rotulo = (string) ($pf['rotulo'] ?? $pf['chave'] ?? '');

        return match ($pf['situacao'] ?? '') {
            LeitorResultados::NEGATIVA => 'verde',
            SemaforoImovel::IPTU_NAO_ENCONTRADA => 'amarelo',
            LeitorResultados::POSITIVA => ($pf['chave'] ?? '') === self::IPTU ? 'consta'
                : str_replace('amarelo', 'consta', collect($gatilhos)->firstWhere('texto', "Prefeitura: {$rotulo}.")['cor'] ?? 'info'),
            default => 'cinza',
        };
    }

    /** @return array{0: string, 1: string} */
    private static function respostaDosOnus(?array $leitura): array
    {
        if ($leitura === null) {
            return ['cinza', 'Não conseguimos ler'];
        }
        $tipos = array_values(array_unique(array_column((array) ($leitura['onus_vigentes'] ?? []), 'tipo')));
        $pesam = array_values(array_filter($tipos, fn ($t) => self::corDoOnus($t) !== 'info'));
        $nomes = fn (array $lista) => self::lista(array_map(fn ($t) => $t === 'compromisso_compra_venda' ? 'promessa de venda' : mb_strtolower(LeituraMatricula::TIPOS_ONUS[$t] ?? $t), $lista));

        return match (true) {
            $tipos === [] => ['verde', 'Nada consta na leitura'],
            $pesam === [] => ['info', 'Não, mas há '.$nomes($tipos)],
            default => [in_array('vermelho', array_map(self::corDoOnus(...), $pesam), true) ? 'vermelho' : 'consta', 'Sim: '.$nomes($pesam)],
        };
    }

    /** @return array{0: string, 1: string} */
    private static function respostaDasLinhas(array $linhas): array
    {
        $positivas = array_filter($linhas, fn ($l) => ($l['situacao'] ?? '') === LeitorResultados::POSITIVA && Semaforo::apontamento((string) ($l['grupo'] ?? ''), LeitorResultados::POSITIVA));
        $situacoes = array_column($linhas, 'situacao');

        return match (true) {
            $positivas !== [] => [in_array('vermelho', array_map(self::corDaLinha(...), $positivas), true) ? 'vermelho' : 'consta',
                'Sim: '.self::lista(array_unique(array_map(fn ($l) => self::POR_GRUPO[self::grupoDaLinha($l)][1], $positivas)))],
            in_array(LeitorResultados::NAO_RESPONDEU, $situacoes, true) => ['cinza', 'Faltou resposta'],
            in_array(LeitorResultados::INDETERMINADA, $situacoes, true) => ['cinza', 'Falta uma certidão'],
            ! in_array(LeitorResultados::NEGATIVA, $situacoes, true) => ['cinza', 'Sem consulta'],
            default => ['verde', 'Nada consta'],
        };
    }

    /** A criminal da Justiça Federal mora no grupo federal, mas pesa e se explica como criminal. */
    private static function grupoDaLinha(array $l): string
    {
        $grupo = (string) ($l['grupo'] ?? '');

        return $grupo === 'judicial_federal' && self::corDaLinha($l) === 'vermelho' ? 'tj_criminal' : $grupo;
    }

    public static function corDoOnus(string $tipo): string
    {
        return match (true) {
            in_array($tipo, SemaforoImovel::ONUS_VERMELHO, true) => 'vermelho',
            in_array($tipo, SemaforoImovel::ONUS_AMARELO, true) => 'consta',
            default => 'info',
        };
    }

    /** A lista do relatório ("Fonte (NOME)"), com o nome da pessoa sem caixa alta. @return list<string> */
    private static function semResposta(array $d): array
    {
        $nomes = [];
        foreach ([...(array) ($d['vendedores'] ?? []), ...(array) ($d['achadosMatricula'] ?? []), ...(array) ($d['donos'] ?? [])] as $p) {
            if (filled($p['nome'] ?? null)) {
                $nomes['('.$p['nome'].')'] = '('.self::nome($p['nome']).')';
            }
        }

        return array_map(fn ($r) => strtr((string) $r, $nomes), array_values(array_filter((array) ($d['semResposta'] ?? []))));
    }

    /**
     * Cada item de MontarRelatorioImovel::CHECKLIST com título de uma linha: [título, o que saiu do título, quem entrega].
     * Ligado ao texto exato: se a lista mudar sem passar por aqui, o item sai como está, e não com a explicação velha.
     */
    private const LISTA = [
        'Declaração de quitação do condomínio, assinada pelo síndico' => ['Declaração de quitação do condomínio', '', 'Síndico'],
        'Certidão negativa de débitos de IPTU' => ['Certidão negativa de IPTU', '', 'Prefeitura'],
        'Certidão de inteiro teor da matrícula, com até 30 dias na data da escritura' => ['Certidão de inteiro teor da matrícula', 'Com até 30 dias na data da escritura.', 'Cartório de imóveis'],
        'Consulta à CNIB (Central Nacional de Indisponibilidade de Bens) em nome de quem vende' => ['Consulta de bens bloqueados (CNIB)', '', 'Cartório de notas'],
        'Habite-se e averbação da construção' => ['Habite-se e averbação da construção', '', 'Prefeitura e cartório'],
        'Vendedor empresa: contrato social e, se ele exigir, a ata que autoriza a venda' => ['Contrato social e ata, se o vendedor é empresa', '', 'Vendedor'],
        'Vendedor casado: assinatura do cônjuge' => ['Assinatura do cônjuge, se quem vende é casado', '', 'Vendedor'],
        'Documentos do dono: RG, CPF e certidão de casamento ou nascimento' => ['Documentos do dono', 'RG, CPF e certidão de casamento ou nascimento.', 'Dono'],
    ];

    /**
     * O item da lista com título de uma linha, a explicação e a quem pedir.
     *
     * @param  array{0: string, 1: string}  $item
     * @return array{titulo: string, apoio: string, quem: ?string, curto: bool}
     */
    public static function itemDaLista(array $item): array
    {
        [$texto, $porque] = $item;
        [$titulo, $apoio, $quem] = self::LISTA[$texto] ?? [$texto, '', null];

        return ['titulo' => $titulo, 'apoio' => trim($apoio.' '.$porque), 'quem' => $quem, 'curto' => isset(self::LISTA[$texto])];
    }

    /**
     * Nome da consulta em uma linha: o muito longo perde o parêntese do fim ("TJMS / e-SAJ: Processos do 1º grau (Mato
     * Grosso do Sul)"), a não ser que assim fique igual a outra da mesma lista.
     *
     * @param  list<string>  $outras
     */
    public static function fonte(string $rotulo, array $outras = []): string
    {
        $curto = fn (string $r) => mb_strlen($r) > 46 ? trim((string) preg_replace('/\s*\([^()]*\)$/u', '', $r)) : $r;
        $iguais = array_filter($outras, fn ($o) => $o !== $rotulo && $curto((string) $o) === $curto($rotulo));

        return $iguais === [] ? $curto($rotulo) : $rotulo;
    }

    /**
     * O resultado de uma consulta como o comprador lê. A origem grava de tudo ("SUCESSO", "NAO_ENCONTRADA", "Negativa",
     * que o leigo lê ao contrário): código vira frase, e texto que diz algo a mais fica.
     *
     * @param  list<array{tribunal?: string}>  $processos  os da mesma pessoa, para contar os desta fonte
     */
    public static function resultado(array $l, array $processos = []): string
    {
        $status = trim((string) ($l['status_texto'] ?? ''));
        $codigo = $status === '' || str_contains($status, '_')
            || preg_match('/^(negativa|positiva|sucesso|nada consta|consta|regular|irregular|emitida|confirmado|conclu[ií]da|indeterminad[oa]|sem registros?|n[aã]o encontrad[oa])$/iu', $status) === 1;
        $situacao = (string) ($l['situacao'] ?? '');

        if (($l['grupo'] ?? '') === 'cadastral' && in_array($situacao, [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA], true)) {
            return $situacao === LeitorResultados::NEGATIVA ? 'Regular' : 'Irregular'.($codigo ? '' : ': '.mb_strtolower($status));
        }
        if ($situacao === LeitorResultados::POSITIVA && ($l['grupo'] ?? '') === 'processos'
            && ($n = count(array_filter($processos, fn ($p) => ($p['tribunal'] ?? null) === ($l['rotulo'] ?? '')))) > 0) {
            return TextoPdf::junto(self::contar($n, 'processo', 'processos'));
        }

        // "Positiva com efeitos de negativa": o débito está parcelado ou suspenso, e a certidão vale como negativa.
        if ($situacao === LeitorResultados::NEGATIVA && preg_match('/positiva.*efeitos? de negativa/iu', $status) === 1) {
            return 'Vale como negativa';
        }

        return match ($situacao) {
            LeitorResultados::NEGATIVA => $codigo ? 'Nada consta' : TextoPdf::junto(TextoPdf::frase($status)),
            LeitorResultados::POSITIVA => $codigo ? 'Consta' : TextoPdf::junto(TextoPdf::frase($status)),
            LeitorResultados::INDETERMINADA => 'Não saiu pela internet',
            LeitorResultados::NAO_RESPONDEU => 'Não respondeu',
            default => 'Não consultada',
        };
    }

    /**
     * Um processo em campos. No relatório, `tribunal` é o nome da consulta; o tribunal mesmo está no número.
     *
     * @return array{tipo: string, tribunal: ?string, numero: string, desde: ?string, valor: ?string}
     */
    public static function processo(array $p): array
    {
        $numero = (string) ($p['numero'] ?? '');
        $segmento = Processo::tribunalDoNumero($numero);

        return [
            'tipo' => TextoPdf::frase($p['classe'] ?? null) ?: 'Processo',
            'tribunal' => $segmento !== null ? TribunalCnj::sigla($segmento) : (trim((string) ($p['tribunal'] ?? '')) ?: null),
            'numero' => Processo::formatarNumero($numero) ?? $numero,
            'desde' => trim((string) ($p['distribuicao'] ?? '')) ?: null,
            'valor' => self::valorDaAcao($p['valor'] ?? null),
        ];
    }

    /** Cabe numa linha, vai numa linha; não cabe, cada dado na sua, em vez de quebrar no meio. @return list<string> */
    private static function emLinhas(array $dados): array
    {
        $dados = array_values($dados);
        $junto = implode(' · ', $dados);

        return $dados === [] || mb_strlen($junto) <= 74 ? array_filter([$junto]) : $dados;
    }

    /** "Fonte (Maria)" e "Outra (Maria)" viram "Maria: Fonte, Outra", uma linha por pessoa. @return list<string> */
    private static function porPessoa(array $sem): array
    {
        $grupos = [];
        foreach ($sem as $r) {
            preg_match('/^(.*) \(([^()]+)\)$/u', $r, $m) === 1 ? $grupos[$m[2]][] = $m[1] : $grupos[$r] = [];
        }

        return array_map(fn ($quem, $fontes) => $fontes === [] ? (string) $quem : $quem.': '.implode(', ', array_map(self::fonte(...), $fontes)), array_keys($grupos), $grupos);
    }

    /** "R$ 1.234,56", "1.234,56", "1234.56" ou 1234.5, sempre como "R$ 1.234,56". Zero e texto não são valor. */
    public static function valor(mixed $valor): ?string
    {
        return self::valorDaAcao($valor);
    }

    private static function valorDaAcao(mixed $valor): ?string
    {
        if (is_string($valor) && (! is_numeric(trim($valor)) || preg_match('/^\d{1,3}(\.\d{3})+$/', trim($valor)) === 1)) {
            $limpo = (string) preg_replace('/[^\d,]/', '', $valor);
            $valor = $limpo === '' ? null : str_replace(',', '.', $limpo);
        }
        $numero = is_numeric($valor) ? (float) $valor : 0.0;

        return $numero > 0 ? TextoPdf::dinheiro('R$ '.number_format($numero, 2, ',', '.')) : null;
    }

    /** "a, b e c". */
    private static function lista(array $itens): string
    {
        $itens = array_values($itens);
        $ultimo = array_pop($itens);

        return $itens === [] ? (string) $ultimo : implode(', ', $itens).' e '.$ultimo;
    }

    private static function contar(int $n, string $um, string $varios): string
    {
        return $n.' '.($n === 1 ? $um : $varios);
    }
}
