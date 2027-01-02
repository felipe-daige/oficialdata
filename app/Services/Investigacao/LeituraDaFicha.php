<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\Certidao;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Investigacao\Cruzamento\ExtratorAtomos;
use App\Services\Investigacao\Cruzamento\Normalizador;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\ParecerLocacao;
use App\Support\Bem;
use App\Support\CertidaoBadge;
use App\Support\DataBr;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\Estudio\FamiliaEstudio;
use App\Support\FonteSensivel;
use App\Support\Mapas\EnderecoTexto;
use App\Support\MesmoCredor;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\NomeFonte;
use App\Support\Parentesco;
use App\Support\Pdf\TextoComprovante;
use App\Support\Uf;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class LeituraDaFicha
{
    public function __construct(private LeitorResultados $leitor, private ArquivoUsuarioService $arquivos, private ProcessosDaPessoa $processos) {}

    /**
     * @param  array<string, string>  $escolhas  O valor que a conta escolheu em cada campo que diverge.
     * @param  list<array{campo: string, label: string, valor: string}>  $informados  O que a pessoa digitou.
     */
    public function montar(int $conta, object $pessoa, array $ficha, array $cartoes, iterable $origens, array $escolhas = [], array $informados = []): array
    {
        $documento = Documento::normalizar($pessoa->documento);
        $pj = strlen($documento) === 14;
        $historico = $fontes = $porCategoria = $recentes = $respondidas = $metadados = [];
        foreach ($ficha['historico'] as $linha) {
            $chave = $linha['chave'];
            if (! FonteSensivel::visivelNoEstudio($chave)) {
                continue;
            }

            $recentes[$chave] ??= $linha;
            $categoria = FamiliaEstudio::categoria($chave);
            $porCategoria[$categoria][$chave] ??= $linha;
            if (self::respondeu($linha)) {
                $respondidas[$chave] ??= $linha;
            }

            $nome = $linha['origem'];
            $data = TextoComprovante::data($linha['consultado_em']);
            $url = $linha['detalhes_url'];
            $pdf = empty($linha['comprovante_estado']) && ! empty($linha['bloco']['comprovante_arquivo'])
                ? $linha['comprovante_url'] : null;
            $sigla = config("orgaos.siglas.{$chave}") ?: $nome;
            $fonte = ['chave' => $chave, 'sigla' => $sigla, 'nome' => $nome, 'data' => $data, 'autor' => null, 'url' => $url, 'pdf' => $pdf];
            $fontes[$categoria][$chave] ??= $fonte;
            if (self::respondeu($linha)) {
                $metadados[$chave] ??= Arr::only($fonte, ['chave', 'nome', 'data', 'url']);
            }
            $historico[] = ['tipo' => 'consulta', 'icone' => 'doc', 'titulo' => $linha['titulo'],
                'apoio' => $linha['resultado_rotulo'] ?? $linha['estado'], 'autor' => null, 'em' => $data, 'url' => $url];
        }

        foreach ($origens as $origem) {
            if (($origem->fonte && ! FonteSensivel::visivelNoEstudio($origem->fonte)) || in_array($origem->tipo, ['consulta', 'alvo'], true)) {
                continue;
            }
            $historico[] = ['tipo' => 'descoberta', 'icone' => 'rede', 'titulo' => $origem->papel ?: 'Vínculo Encontrado',
                'apoio' => $origem->partida, 'autor' => null, 'em' => TextoComprovante::data($origem->created_at),
                'url' => $origem->partida_id ? '#perfil/'.$origem->partida_id : null];
        }
        usort($historico, fn ($a, $b) => TextoComprovante::ordemData($b['em']) <=> TextoComprovante::ordemData($a['em']));

        $identidade = $this->identidade($ficha, $respondidas['cadastro']['bloco'] ?? [], $metadados, $escolhas, $informados);
        $contatos = $this->contatos($respondidas);
        [$vinculos, $empresas] = $this->vinculos($respondidas, $pj, $documento);
        [$bens, $donas] = $this->bens($conta, $documento, $cartoes);
        $outros_bens = $this->outrosBens($conta, $documento);
        $dividas = $this->dividas($recentes, $donas);
        $leituraProcessos = $this->processos->ler($porCategoria['processos'] ?? [], $ficha['resumo']['nome'] ?? $pessoa->nome ?? '', $conta);
        [$processos, $falhasProcessos] = $this->processos($leituraProcessos);
        $credito = $this->credito($ficha, $recentes, $respondidas, $leituraProcessos['itens'], $pj, $dividas['uniao'] ?? null);
        $certidoes = $this->certidoes($conta, $documento, $porCategoria['certidoes'] ?? [], $ficha['historico']);
        $integridade = $this->integridade($recentes, $empresas);
        foreach ($certidoes ?? [] as $certidao) {
            $chave = $certidao['chave'];
            $fontes['certidoes'][$chave] ??= ['chave' => $chave, 'sigla' => $certidao['orgao'], 'nome' => $certidao['titulo'],
                'data' => $certidao['emitida_em'], 'autor' => null, 'url' => $certidao['url'], 'pdf' => null];
            $fontes['certidoes'][$chave]['pdf'] = $certidao['pdf'] ?? $fontes['certidoes'][$chave]['pdf'];
        }

        $obito = $this->obito($respondidas);
        $situacao_cpf = $this->situacaoCadastral($respondidas, $pj);
        $divergencias = count(array_filter(array_merge(...array_column($identidade['grupos'] ?? [], 'campos')), fn ($campo) => $campo['conferir']));
        $falta = fn (string $categoria) => isset($porCategoria[$categoria])
            && ! array_intersect_key($porCategoria[$categoria], $respondidas) ? 'Sem resposta das fontes consultadas.' : null;
        $contar = fn (int $n, string $um, string $muitos) => $n === 1 ? "1 {$um}" : number_format($n, 0, ',', '.')." {$muitos}";
        $status = $ficha['situacao'] ?? null;
        $idade = $ficha['resumo']['idade'] ?? null;
        $nome = $ficha['resumo']['nome'] ?? null;
        $sexo = Str::lower((string) (collect($ficha['campos_estudio'])->firstWhere('label', 'Sexo')['valor'] ?? ''));
        $feminino = in_array($sexo, ['feminino', 'f'], true);
        $masculino = in_array($sexo, ['masculino', 'm'], true);
        $re = $pj ? 'parte ré' : ($feminino ? 'ré' : ($masculino ? 'réu' : 'parte ré'));
        $respostaProcessos = null;
        if ($processos !== null) {
            $n = $processos['total'];
            $respostaProcessos = match (true) {
                $processos['re'] > 0 && $n === 1 => "É {$re} no único processo encontrado.",
                // Quase ninguém informa o lado: comparar com o total faria o número parecer pequeno.
                $processos['re'] > 0 && $n < $processos['sem_lado'] * 2 => "É {$re} em ".$contar($processos['re'], 'processo', 'processos')
                    .'. '.$contar($processos['sem_lado'], 'processo não informa', 'processos não informam').' o lado.',
                $processos['re'] > 0 => "É {$re} em {$processos['re']} de ".$contar($n, 'processo', 'processos').'.',
                $n > 0 => 'Encontramos '.$contar($n, 'processo', 'processos').'.',
                in_array('tem', array_column($processos['ufs'], 'estado'), true) => 'Há processos sem contagem informada.',
                $falhasProcessos > 0 => null,
                default => 'Nenhum processo nos tribunais que responderam.',
            };
            if ($processos['ativos'] > 0) {
                $respostaProcessos .= ' '.$contar($processos['ativos'], 'segue', 'seguem').' em andamento.';
            }
            if ($falhasProcessos > 0) {
                $respostaProcessos = trim($respostaProcessos.' '.($falhasProcessos === 1 ? 'Uma fonte ficou sem resposta.' : "{$falhasProcessos} fontes ficaram sem resposta."));
            }
        }
        $respostaDividas = match (true) {
            ($dividas['total'] ?? 0) > 0 => Dinheiro::brl($dividas['total']).' em dívidas registradas.',
            ! empty($dividas['itens']) => $contar(count($dividas['itens']), 'registro de dívida', 'registros de dívida').'.',
            $dividas !== null => 'Nenhuma dívida nas fontes que responderam.',
            default => $falta('dividas'),
        };
        $certidoesAtencao = array_filter($certidoes ?? [], fn ($c) => $c['estado'] === 'at');
        $porSituacao = array_count_values(array_column($certidoes ?? [], 'situacao'));
        $listas = $integridade['listas'] ?? [];
        $apontamentos = count(array_filter($listas, fn ($l) => $l['estado'] === 'at'));
        $listasSem = count(array_filter($listas, fn ($l) => $l['estado'] === 'nao'));
        $negativacoes = $credito['negativacoes'] ?? null;
        $respostas = [
            'identidade' => match (true) {
                ($obito['estado'] ?? null) === 'at' => 'Há registro de óbito desta pessoa.',
                $divergencias > 0 => $contar($divergencias, 'dado diverge', 'dados divergem').' entre as fontes.',
                $status !== null => ($pj ? 'Empresa' : 'CPF').' com situação '.mb_strtolower($status).'.',
                $identidade !== null => 'Há dados de identificação na ficha.',
                default => $falta('identidade'),
            },
            'localizar' => $contatos ? $contar(count($contatos), 'contato encontrado', 'contatos encontrados').'.' : $falta('localizar'),
            'vinculos' => $vinculos !== null ? $contar(count($vinculos['nos']), 'vínculo encontrado', 'vínculos encontrados').'.' : $falta('vinculos'),
            'bens' => match (true) {
                $donas !== [] => $contar(count($donas), 'imóvel confirmado na matrícula', 'imóveis confirmados na matrícula').'.',
                $bens !== null => $contar(count($bens), 'imóvel encontrado', 'imóveis encontrados').'.',
                $outros_bens !== null => 'Nenhum imóvel encontrado, mas há outros bens.',
                ($respondidas['pesquisa_previa_bens']['bloco']['nada_consta'] ?? null) === true => 'Nenhum imóvel na pesquisa prévia.',
                default => $falta('bens'),
            },
            'dividas' => $respostaDividas,
            'credito' => match (true) {
                isset($credito['score']) => 'Score '.$credito['score'].($negativacoes > 0 ? ', com '.$contar($negativacoes, 'negativação', 'negativações') : '').'.',
                $negativacoes > 0 => $contar($negativacoes, 'negativação', 'negativações').'.',
                $negativacoes === 0 => 'Sem negativações nas bases que responderam.',
                isset($credito['renda']) => 'Renda presumida de '.Dinheiro::brl($credito['renda']).'.',
                default => $falta('credito'),
            },
            'processos' => $respostaProcessos,
            'certidoes' => match (true) {
                count($certidoesAtencao) > 0 => $contar(count($certidoesAtencao), 'certidão pede', 'certidões pedem').' atenção.',
                isset($porSituacao['vencida']) => $contar($porSituacao['vencida'], 'certidão venceu', 'certidões venceram').'.',
                isset($porSituacao['em_dia']) => $contar($porSituacao['em_dia'], 'certidão disponível', 'certidões disponíveis').'.',
                $certidoes === null => null,
                in_array('vai', array_column($certidoes, 'estado'), true) => 'Há certidão em emissão.',
                default => 'Sem resposta para as certidões pedidas.',
            },
            'integridade' => match (true) {
                $apontamentos > 0 => $contar($apontamentos, 'lista trouxe', 'listas trouxeram').' apontamentos.',
                $listasSem > 0 => $contar($listasSem, 'lista ficou', 'listas ficaram').' sem resposta.',
                $listas !== [] => 'Nada consta nas listas consultadas.',
                default => null,
            },
        ];
        $debitos = array_filter($dividas['itens'] ?? [], fn ($d) => $d['fora'] !== 'pago');
        $atencoes = [
            'identidade' => $divergencias > 0 || ($obito['estado'] ?? null) === 'at' || ($situacao_cpf['estado'] ?? null) === 'at', 'dividas' => (bool) $debitos, 'credito' => ($credito['atencao'] ?? false) || $negativacoes > 0,
            'processos' => ($processos['re'] ?? 0) > 0 || $falhasProcessos > 0, 'certidoes' => (bool) $certidoesAtencao,
            'integridade' => $apontamentos > 0,
        ];
        $destaques = array_filter(array_intersect_key($respostas, array_filter($atencoes)));
        $conclusao = implode(' ', array_slice(array_values($destaques), 0, 2));
        $respostas = ['resumo' => $conclusao ?: (array_values(array_filter($respostas))[0] ?? null)] + $respostas;
        $tipos = array_count_values(array_map(fn ($chave) => Str::before($chave, '|'), array_keys($contatos)));
        $campos = array_merge(...array_column($identidade['grupos'] ?? [], 'campos'));
        $conferem = array_filter($campos, fn ($c) => $c['escolhido'] !== null || max(array_map(fn ($v) => count($v['fontes']), $c['valores'])) > 1);
        $abertura = collect($campos)->firstWhere('chave', 'abertura')['valor'] ?? null;
        $ligados = collect(array_keys($vinculos['nos'] ?? []));
        $empresasLigadas = $ligados->filter(fn ($id) => str_starts_with($id, 'pj_'))->count();
        $lado = $pj || $feminino ? 'Ré' : ($masculino ? 'Réu' : 'Parte Ré');
        $imoveis = count($bens ?? []);
        $juntar = fn (array $partes, string $cola = ' e ') => implode($cola, array_slice(array_values(array_filter($partes)), 0, 2)) ?: null;
        $parte = fn (?int $n, string $um, string $muitos) => $n ? $contar($n, $um, $muitos) : null;
        $fontesSem = fn (int $n) => $parte($n, 'Fonte sem Resposta', 'Fontes sem Resposta');
        $frases = [
            'identidade' => match (true) {
                ($obito['estado'] ?? null) === 'at' => $obito['rotulo'],
                ($situacao_cpf['estado'] ?? null) === 'at' => $situacao_cpf['rotulo'],
                $divergencias > 0 => $contar($divergencias, 'Dado Diverge', 'Dados Divergem'),
                $conferem !== [] => 'Dados Conferem',
                $pj && $abertura !== null => 'Aberta em '.substr($abertura, -4),
                $situacao_cpf !== null => $situacao_cpf['rotulo'],
                $identidade !== null => $contar(count($campos), 'Dado na Ficha', 'Dados na Ficha'),
                default => null,
            },
            'localizar' => $juntar([$parte($tipos['telefone'] ?? 0, 'Telefone', 'Telefones'), $parte($tipos['endereco'] ?? 0, 'Endereço', 'Endereços'),
                $parte($tipos['email'] ?? 0, 'E-mail', 'E-mails')]),
            'vinculos' => match (true) {
                $ligados->isEmpty() => null,
                $pj => $contar($ligados->count(), 'Sócio', 'Sócios'),
                $empresasLigadas === 0 => $contar($ligados->count(), 'Pessoa', 'Pessoas'),
                $empresasLigadas === $ligados->count() => $contar($empresasLigadas, 'Empresa', 'Empresas'),
                default => $contar($ligados->count(), '', 'Pessoas e Empresas'),
            },
            'bens' => $juntar([$parte($imoveis, 'Imóvel', 'Imóveis'), ...array_column($outros_bens ?? [], 'rotulo')])
                ?? ($respostas['bens'] === 'Nenhum imóvel na pesquisa prévia.' ? 'Nenhum Imóvel' : null),
            'dividas' => match (true) {
                $dividas === null => null,
                $dividas['total'] > 0 => Dinheiro::brl($dividas['total']),
                $dividas['uniao'] > 0 => Dinheiro::brl($dividas['uniao']).' à União',
                (bool) $debitos => $contar(count($debitos), 'Registro de Dívida', 'Registros de Dívida'),
                $dividas['itens'] !== [] => 'Sem Dívida em Aberto',
                default => $fontesSem(count(array_diff_key($porCategoria['dividas'], $respondidas))) ?? 'Nada Consta',
            },
            'credito' => match (true) {
                isset($credito['score']) => 'Score '.$credito['score'].(filled($credito['faixa']) ? ', '.Str::title($credito['faixa']) : ''),
                $negativacoes > 0 => $contar($negativacoes, 'Negativação', 'Negativações'),
                $negativacoes === 0 => 'Sem Negativações',
                isset($credito['renda']) => 'Renda de '.Dinheiro::brl($credito['renda']),
                default => null,
            },
            'processos' => match (true) {
                $processos === null => null,
                $processos['re'] > 0 => "{$lado} em ".$contar($processos['re'], 'Processo', 'Processos'),
                $processos['total'] > 0 => $contar($processos['total'], 'Processo', 'Processos'),
                in_array('tem', array_column($processos['ufs'], 'estado'), true) => 'Há Processos',
                default => $fontesSem($falhasProcessos) ?? 'Nada Consta',
            },
            'certidoes' => $juntar([$parte($porSituacao['positiva'] ?? 0, 'Positiva', 'Positivas'), $parte($porSituacao['vence_logo'] ?? 0, 'Vence em Breve', 'Vencem em Breve'),
                $parte($porSituacao['vencida'] ?? 0, 'Vencida', 'Vencidas'), $parte($porSituacao['em_dia'] ?? 0, 'em Dia', 'em Dia')], ', ')
                ?? $parte($porSituacao['emissao'] ?? 0, 'em Emissão', 'em Emissão'),
            'integridade' => match (true) {
                $apontamentos > 0 => $contar($apontamentos, 'Lista com Registro', 'Listas com Registro'),
                $listasSem > 0 => $contar($listasSem, 'Lista sem Resposta', 'Listas sem Resposta'),
                $listas !== [] => 'Nada Consta',
                default => null,
            },
        ];
        $menu = ['resumo' => ['texto' => $respostas['resumo'] ? 'O Que Importa' : 'Comece por Aqui', 'atencao' => false]];
        foreach ($frases as $categoria => $frase) {
            $menu[$categoria] = ['texto' => $frase ?? (isset($porCategoria[$categoria]) || $categoria === 'certidoes' && $certidoes ? 'Sem Resposta' : 'Ainda Não Consultado'),
                'atencao' => $atencoes[$categoria] ?? false];
        }
        // O endereço responde melhor que o telefone a "Onde Achar?".
        ksort($contatos);
        $primeiroContato = collect($contatos)->first(fn ($_, $c) => str_starts_with($c, 'endereco|')) ?? Arr::first($contatos);
        $perguntas = [
            'quem' => $nome || $status ? ['valor' => $nome ?? $status, 'apoio' => $idade !== null ? "{$idade} anos" : $status] : null,
            'onde' => $pj ? ($vinculos ? ['valor' => $contar(count($vinculos['nos']), 'vínculo societário', 'vínculos societários'), 'apoio' => null] : null)
                : ($primeiroContato ? ['valor' => $primeiroContato, 'apoio' => $respostas['localizar']] : null),
            'tem' => $respostas['bens'] ? ['valor' => rtrim($respostas['bens'], '.'), 'apoio' => null] : null,
            'deve' => $respostaDividas ? ['valor' => rtrim($respostaDividas, '.'), 'apoio' => ($dividas['uniao'] ?? 0) > 0
                ? Dinheiro::brl($dividas['uniao']).' à União' : null] : null,
        ];
        $passos = [];
        foreach ($cartoes as $cartao) {
            if (isset($bens[$cartao['bem_id']]) && ($atalho = $cartao['atalho'] ?? null)) {
                $passos['bens'] = ['categoria' => 'bens', 'titulo' => $atalho['titulo'], 'apoio' => $cartao['titulo'],
                    'acao' => ['tipo' => 'categoria', 'chave' => 'bens']];
                break;
            }
        }
        foreach (array_filter($atencoes) as $categoria => $atencao) {
            $passos[$categoria] ??= ['categoria' => $categoria, 'titulo' => 'Ver '.match ($categoria) {
                'dividas' => 'Dívidas', 'credito' => 'Crédito', 'certidoes' => 'Certidões', default => Str::ucfirst($categoria),
            }, 'apoio' => $respostas[$categoria], 'acao' => ['tipo' => 'categoria', 'chave' => $categoria]];
        }

        return compact('respostas', 'menu', 'perguntas', 'identidade', 'obito', 'situacao_cpf', 'vinculos', 'bens', 'outros_bens', 'dividas', 'credito', 'processos', 'certidoes', 'integridade')
            + ['passos' => array_slice(array_values($passos), 0, 3), 'historico' => $historico ?: null,
                'fontes' => $fontes ? array_map('array_values', $fontes) : null];
    }

    public static function respondeu(array $linha): bool
    {
        return ($linha['estado'] === 'Consultado' || $linha['chave'] === 'cadastro' && ! empty($linha['bloco']['razao_social']))
            && ($linha['indicador']['estado'] ?? null) !== 'atencao'
            && empty($linha['bloco']['sem_emissao'])
            && ! in_array(Str::slug((string) ($linha['bloco']['status_consulta'] ?? '')), ['indeterminado', 'indeterminada', 'nao-consultada', 'fatal', 'retry', 'em-emissao'], true)
            && ! preg_match('/^(indetermin|indispon|timeout|erro|falha|pendente|fora do ar|sem resposta)/i', (string) ($linha['bloco']['status'] ?? ''));
    }

    /** Os valores entre os quais a conta pode escolher, por campo da identidade. */
    public function valoresDaIdentidade(array $ficha, array $informados = []): array
    {
        $cadastro = collect($ficha['historico'])->first(fn ($l) => $l['chave'] === 'cadastro' && self::respondeu($l))['bloco'] ?? [];
        $grupos = $this->identidade($ficha, $cadastro, [])['grupos'] ?? [];
        $valores = [];
        foreach (array_merge(...array_column($grupos, 'campos')) as $campo) {
            $valores[$campo['chave']] = array_column($campo['valores'], 'valor');
        }
        foreach ($this->informadosPorCampo($informados) as $chave => $valor) {
            if (isset($valores[$chave])) {
                $valores[$chave][] = $valor;
            }
        }

        return $valores;
    }

    /** O rótulo digitado cai no campo da consulta. Gênero vem como Sexo. */
    private function informadosPorCampo(array $informados): array
    {
        $campos = [];
        foreach ($informados as $item) {
            $chave = Str::slug($item['label'], '_');
            $campos[$chave === 'genero' ? 'sexo' : $chave] = $item['valor'];
        }

        return $campos;
    }

    /** Óbito só se afirma com registro. A ausência dele só vem de consulta de óbito, nunca do CPF regular. */
    private function obito(array $respondidas): ?array
    {
        $sem = null;
        foreach (['obito', 'obito_parentescos', 'cadastro_pf'] as $chave) {
            $linha = $respondidas[$chave] ?? null;
            $consta = $linha['bloco'][$chave === 'cadastro_pf' ? 'falecido' : 'consta_obito'] ?? null;
            if ($chave === 'cadastro_pf' && Str::slug((string) ($linha['situacao_publicada'] ?? '')) === 'titular-falecido') {
                $consta = true;
            }
            if ($consta === true) {
                $quando = TextoComprovante::data($linha['bloco']['data_obito'] ?? null) ?? (($linha['bloco']['ano_obito'] ?? null) ?: null);

                return $this->seloDaLinha($linha, 'at', $quando ? "Óbito em {$quando}" : 'Óbito Registrado');
            }
            if ($consta === false && $chave !== 'cadastro_pf') {
                $sem ??= $this->seloDaLinha($linha, 'ok', 'Sem Óbito Registrado');
            }
        }

        return $sem;
    }

    private function situacaoCadastral(array $respondidas, bool $pj): ?array
    {
        $linha = $respondidas[$pj ? 'cadastro' : 'cadastro_pf'] ?? null;
        $situacao = $pj ? ($linha['bloco']['situacao_cadastral'] ?? null) : ($linha['situacao_publicada'] ?? null);
        if (! is_string($situacao) || blank($situacao)) {
            return null;
        }
        $regular = in_array(Str::slug($situacao), $pj ? ['ativa'] : ['regular'], true);

        return $this->seloDaLinha($linha, $regular ? 'ok' : 'at', ($pj ? 'Empresa ' : 'CPF ').str_replace(' De ', ' de ', Str::title($situacao)));
    }

    private function seloDaLinha(array $linha, string $estado, string $rotulo): array
    {
        return compact('estado', 'rotulo') + ['em' => TextoComprovante::data($linha['consultado_em']), 'url' => $linha['detalhes_url']];
    }

    private function identidade(array $ficha, array $cadastro, array $fontes, array $escolhas = [], array $informados = []): ?array
    {
        $normalizar = fn (string $valor) => Str::lower(Str::ascii(Str::squish($valor)));
        $informados = $this->informadosPorCampo($informados);
        $grupos = ['Registro' => [], 'Dados Pessoais' => [], 'Atividade' => [], 'Sede' => []];
        $campos = $ficha['campos_estudio'];
        $cadastro['atividade_principal'] ??= collect($cadastro['cnaes'] ?? [])->firstWhere('principal', true)['descricao'] ?? null;
        $sede = is_array($cadastro['endereco'] ?? null) ? $cadastro['endereco'] : [];
        if ($sede !== []) {
            $cadastro['endereco'] = str_replace(' · ', ', ', EnderecoTexto::formatar($cadastro['endereco']));
        }
        if (($capital = Dinheiro::lerReais($cadastro['capital_social'] ?? null)) !== null) {
            $cadastro['capital_social'] = Dinheiro::brl($capital);
        }
        foreach ([
            'razao_social' => 'Razão Social', 'nome_fantasia' => 'Nome Fantasia', 'situacao_cadastral' => 'Situação',
            'data_inicio_atividade' => 'Abertura', 'abertura' => 'Abertura', 'atividade_principal' => 'Atividade Principal',
            'porte' => 'Porte', 'capital_social' => 'Capital', 'endereco' => 'Endereço',
        ] as $chave => $label) {
            if (is_scalar($cadastro[$chave] ?? null) && filled($cadastro[$chave])) {
                $campos[] = ['label' => $label, 'valor' => $label === 'Abertura' ? TextoComprovante::data($cadastro[$chave]) : (string) $cadastro[$chave],
                    'fontes' => [['chave' => 'cadastro']]];
            }
        }
        foreach ($ficha['cruzamentos']['identidade'] ?? [] as $cruzamento) {
            $label = match ($cruzamento['campo']) {
                'nome' => 'Nome', 'nascimento' => 'Nascimento', 'situacao' => 'Situação', default => null,
            };
            if ($label === null) {
                continue;
            }
            foreach ($cruzamento['valores'] as $valor) {
                $campos[] = ['label' => $label, 'valor' => $label === 'Nascimento' ? TextoComprovante::data($valor['valor']) : $valor['valor'],
                    'fontes' => array_map(fn ($chave) => compact('chave'), $valor['fontes'])];
            }
        }
        foreach ($campos as $campo) {
            $valor = $campo['valor'];
            $rotulo = $campo['label'];
            if ($valor === null) {
                continue;
            }
            $chave = Str::slug($rotulo, '_');
            $grupo = match ($rotulo) {
                'Nome', 'Nome civil', 'Nome social', 'Razão Social', 'Nome Fantasia', 'Situação', 'Abertura', 'Inscrição no CPF' => 'Registro',
                'Atividade Principal', 'Porte', 'Capital', 'Profissão', 'Fonte de renda' => 'Atividade',
                'Endereço' => 'Sede',
                default => 'Dados Pessoais',
            };
            $normalizado = $normalizar($valor);
            foreach ($campo['fontes'] as $fonte) {
                if (FonteSensivel::visivelNoEstudio($fonte['chave'])) {
                    $grupos[$grupo][$chave]['rotulo'] = Str::title($rotulo);
                    $grupos[$grupo][$chave]['valores'][$normalizado]['valor'] ??= $valor;
                    $grupos[$grupo][$chave]['valores'][$normalizado]['fontes'][$fonte['chave']] = $fontes[$fonte['chave']]
                        ?? ['chave' => $fonte['chave'], 'nome' => $fonte['origem'] ?? $fonte['chave'],
                            'data' => TextoComprovante::data($fonte['consultado_em'] ?? null), 'url' => $fonte['detalhes_url'] ?? null];
                }
            }
        }
        $saida = [];
        foreach (array_filter($grupos) as $titulo => $grupo) {
            $campos = [];
            foreach ($grupo as $chave => $campo) {
                $valores = array_values(array_map(fn ($v) => ['valor' => $v['valor'], 'fontes' => array_values($v['fontes'])], $campo['valores']));
                $diverge = count($valores) > 1;
                $informado = $informados[$chave] ?? null;
                $possiveis = array_column($valores, 'valor');
                $difere = $diverge || $informado !== null && Str::slug($informado, '') !== Str::slug($possiveis[0], '');
                $escolhido = ! $difere || ! isset($escolhas[$chave]) ? null
                    : Arr::first([...$possiveis, ...array_filter([$informado])], fn ($v) => $normalizar($v) === $normalizar($escolhas[$chave]));
                $campos[] = ['chave' => $chave, 'rotulo' => $campo['rotulo'], 'valor' => $diverge ? null : $valores[0]['valor'],
                    'diverge' => $diverge, 'escolhido' => $escolhido, 'conferir' => $difere && $escolhido === null, 'valores' => $valores, 'consultar' => null];
                if ($chave === 'endereco' && ! $difere) {
                    $campos = [...array_slice($campos, 0, -1), ...$this->sedeEmLinhas(end($campos), $sede)];
                }
            }
            $saida[] = compact('titulo', 'campos');
        }

        return $saida ? ['grupos' => $saida] : null;
    }

    /** Uma linha para a rua e uma para cada parte. Com divergência a sede fica inteira, porque a escolha é entre textos inteiros. */
    private function sedeEmLinhas(array $campo, array $sede): array
    {
        $texto = fn (string $chave) => is_scalar($sede[$chave] ?? null) ? trim((string) $sede[$chave]) : '';
        $rua = trim($texto('tipo_logradouro').' '.$texto('logradouro'));
        if ($rua === '') {
            return [$campo];
        }
        $partes = array_filter([
            'endereco' => ['Endereço', implode(', ', array_filter([$rua, $texto('numero')]))],
            'endereco_complemento' => ['Complemento', $texto('complemento')],
            'endereco_bairro' => ['Bairro', $texto('bairro')],
            'endereco_cidade' => ['Cidade', implode('/', array_filter([$texto('municipio'), $texto('uf')]))],
            'endereco_cep' => ['CEP', preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $texto('cep'))],
        ], fn ($p) => $p[1] !== '');

        return array_values(array_map(fn ($chave, $p) => ['chave' => $chave, 'rotulo' => $p[0], 'valor' => $p[1],
            'valores' => [['valor' => $p[1], 'fontes' => $campo['valores'][0]['fontes']]]] + $campo, array_keys($partes), $partes));
    }

    private function contatos(array $respondidas): array
    {
        $extrator = new ExtratorAtomos;
        $normalizador = new Normalizador;
        $contatos = [];
        foreach (Arr::only($respondidas, ['cadastro_quod', 'investigativa_cpf', 'cadastro_pf', 'cadastro', 'titular_telefone', 'titular_email']) as $chave => $linha) {
            foreach ($extrator->extrair($chave, $linha['bloco']) as $atomo) {
                if (in_array($atomo->tipo, ['telefone', 'email', 'endereco'], true) && ($chave !== 'titular_telefone' || $atomo->tipo === 'telefone')) {
                    $contatos[$atomo->tipo.'|'.$normalizador->chave($atomo)] ??= $atomo->valor;
                }
            }
            if ($chave === 'cadastro') {
                $b = $linha['bloco'];
                $b['telefone'] ??= $b['telefone_1'] ?? null;
                if (is_array($b['endereco'] ?? null)) {
                    $b['endereco'] = str_replace(' · ', ', ', EnderecoTexto::formatar($b['endereco']));
                }
                foreach (['telefone', 'email', 'endereco'] as $tipo) {
                    if (is_string($b[$tipo] ?? null) && filled($b[$tipo])) {
                        $contatos[$tipo.'|'.$b[$tipo]] = $b[$tipo];
                    }
                }
            }
        }

        return $contatos;
    }

    private function vinculos(array $respondidas, bool $pj, string $documento): array
    {
        $cadastro = $respondidas['cadastro']['bloco'] ?? [];
        $participacao = $respondidas['participacao_societaria']['bloco'] ?? [];
        $privada = $respondidas['investigativa_cpf']['bloco'] ?? [];
        $nos = $ligados = $empresas = [];
        $papeis = $pj ? ['qsa' => $cadastro['qsa'] ?? []] : [
            'participacoes' => $participacao['participacoes'] ?? [], 'encerradas' => $participacao['encerradas'] ?? [],
            'parentes' => $privada['parentes'] ?? [],
        ];
        if (! $pj) {
            foreach (['mae' => 'Mãe', 'pai' => 'Pai'] as $campo => $parentesco) {
                if (filled($privada[$campo] ?? null)) {
                    $papeis['parentes'][] = ['nome' => $privada[$campo], 'parentesco' => $parentesco];
                }
            }
        }
        if (! array_filter($papeis)) {
            return [null, []];
        }

        $grafo = app(GrafoService::class);
        $porSocio = [];
        foreach ($papeis as $tipo => $itens) {
            foreach (array_filter((array) $itens, 'is_array') as $item) {
                $publicado = (string) ($item['cnpj'] ?? $item['cpf_cnpj'] ?? $item['cpf'] ?? '');
                $doc = Documento::normalizar($publicado);
                $nome = $item['nome'] ?? $item['razao_social'] ?? null;
                if (! str_contains($publicado, '*') && ($tipo !== 'qsa' || strlen($doc) === 14) && in_array(strlen($doc), [11, 14], true)) {
                    $id = $grafo->idPessoa($doc);
                } elseif ($tipo === 'qsa' && is_string($nome) && filled($nome)) {
                    $id = $grafo->idMascarado($publicado, $nome);
                } elseif ($tipo === 'parentes' && is_string($nome) && filled($nome)) {
                    $id = $grafo->idInformacao('pessoa_relacionada', $nome.'|'.$grafo->idPessoa($documento));
                } else {
                    continue;
                }

                $nos[$id] ??= ['nome' => is_string($nome) && filled($nome) ? $nome : null,
                    'percentual' => is_numeric($item['percentual'] ?? null) ? (float) $item['percentual'] : null,
                    'desde' => TextoComprovante::data($item['data_entrada'] ?? null),
                    'situacao' => $item['situacao_cadastral'] ?? null,
                    'motivo' => $tipo === 'parentes' ? (Parentesco::rotulo($item['parentesco'] ?? null) ?? 'Parente citado pela fonte.') : ($item['qualificacao']
                        ?? ($tipo === 'encerradas' ? 'Participação Encerrada' : 'Participação Societária'))];
                if (in_array($tipo, ['participacoes', 'encerradas'], true) && strlen($doc) === 14 && filled($nome)) {
                    $empresas[$doc] = ['nome' => $nome, 'documento' => Documento::formatar($doc), 'verificada' => false, 'perfil' => null];
                    foreach (array_filter((array) ($item['socios'] ?? []), 'is_array') as $socio) {
                        $docSocio = (string) ($socio['cpf_cnpj'] ?? '');
                        if (! str_contains($docSocio, '*') && Documento::valido($docSocio)) {
                            $porSocio[$grafo->idPessoa($docSocio)][] = $id;
                        }
                    }
                }
            }
        }
        foreach ($porSocio as $socio => $ids) {
            if (isset($nos[$socio])) {
                foreach (array_unique($ids) as $empresa) {
                    $ligados[] = ['de' => $socio, 'para' => $empresa, 'motivo' => 'O Quadro Societário cita esta pessoa.'];
                }
            }
        }

        // O sócio com CPF oculto troca de id quando a rede descobre quem ele é. A tela diz quantos são.
        $sem_documento = count(preg_grep('/^masc_/', array_keys($nos)));

        return [$nos ? compact('nos', 'ligados', 'sem_documento') : null, array_values($empresas)];
    }

    private function bens(int $conta, string $documento, array $cartoes): array
    {
        if ($cartoes === []) {
            return [null, []];
        }

        $registros = BemEncontrado::doUsuario($conta)->where('alvo_documento', $documento)
            ->whereIn('id', array_column($cartoes, 'bem_id'))->get(['id', 'fonte', 'detalhes'])->keyBy('id');
        $bens = $donas = [];
        foreach ($cartoes as $cartao) {
            $id = $cartao['bem_id'];
            $registro = $registros->get($id);
            if ($registro === null || ! FonteSensivel::visivelNoEstudio((string) $registro->fonte)) {
                continue;
            }
            $leitura = $registro->detalhes['matricula_explicada'] ?? [];
            $etapa = match ($cartao['situacao']) {
                'confirmado' => 'dona', 'foi' => 'vendeu', default => isset($leitura['leitura_id']) ? 'lida' : 'achado',
            };
            $onus = array_values(array_filter((array) ($leitura['onus'] ?? []), 'is_string'));
            $bens[$id] = ['etapa' => $etapa, 'valor' => Dinheiro::lerReais($leitura['valor'] ?? null), 'ano' => null,
                'penhora' => ($leitura['onus_conhecidos'] ?? false) ? (bool) preg_grep('/^penhora$/iu', $onus) : null,
                'onus' => array_values(array_unique(array_map(fn ($o) => LeituraMatricula::TIPOS_ONUS[mb_strtolower($o)] ?? $o, $onus))),
                'divida' => is_string($leitura['divida'] ?? null) ? $leitura['divida'] : null, 'lida_em' => TextoComprovante::data($leitura['emitido_em'] ?? null)];
            if ($etapa === 'dona') {
                $donas[$id] = $cartao['titulo'];
            }
        }

        return [$bens ?: null, $donas];
    }

    /** Marca, veículo e valor a receber não são imóvel: cada tipo vira uma linha com os próprios itens. */
    private function outrosBens(int $conta, string $documento): ?array
    {
        $nomes = [Bem::TIPO_MARCA => ['Marca', 'Marcas'], Bem::TIPO_VEICULO => ['Veículo', 'Veículos'], Bem::TIPO_CREDITO => ['Valores a Receber', 'Valores a Receber']];
        $porTipo = BemEncontrado::doUsuario($conta)->where('alvo_documento', $documento)->whereIn('tipo', array_keys($nomes))
            ->latest('consultado_em')->orderBy('id')->get(['id', 'tipo', 'identificador', 'descricao', 'fonte', 'detalhes', 'consulta_lote_id', 'consultado_em'])
            ->filter(fn ($bem) => FonteSensivel::visivelNoEstudio((string) $bem->fonte))->groupBy('tipo');
        $linhas = [];
        foreach ($nomes as $tipo => [$um, $muitos]) {
            $itens = collect($porTipo[$tipo] ?? [])->map(fn (BemEncontrado $bem) => [
                'id' => $bem->id,
                'titulo' => match ($tipo) {
                    Bem::TIPO_CREDITO => 'Banco Central',
                    Bem::TIPO_MARCA => $bem->detalhes['marca'] ?? $bem->identificador,
                    default => str_replace(' · ', ', ', $bem->descricao ?: $bem->identificador),
                },
                'apoio' => match (true) {
                    $tipo === Bem::TIPO_CREDITO => 'Valor Não Informado',
                    $tipo === Bem::TIPO_MARCA && filled($bem->detalhes['classe'] ?? null) => 'Classe '.$bem->detalhes['classe'],
                    default => null,
                },
                'em' => TextoComprovante::data($bem->consultado_em),
                'url' => $bem->consulta_lote_id ? route('app.consulta.lote.show', ['id' => $bem->consulta_lote_id]).'?fonte='.rawurlencode((string) $bem->fonte) : null,
            ])->all();
            if ($total = count($itens)) {
                $linhas[] = ['tipo' => $tipo, 'total' => $total,
                    'rotulo' => $tipo === Bem::TIPO_CREDITO ? $um : number_format($total, 0, ',', '.').' '.($total === 1 ? $um : $muitos), 'itens' => $itens];
            }
        }

        return $linhas ?: null;
    }

    private function dividas(array $recentes, array $donas): ?array
    {
        $itens = $efeitos = $porFonte = $nadas = [];
        $respondeu = $uniaoAberta = $temUniao = false;
        $uniao = null;
        $cadin = DividaEstudio::CADIN;
        foreach (['pgfn_devedores', 'protestos', 'pge_sp_divida_ativa', ...$cadin] as $chave) {
            $linha = $recentes[$chave] ?? null;
            if ($linha === null || ! self::respondeu($linha)) {
                continue;
            }
            $divida = $linha['divida'] ?? null;
            if (in_array($chave, $cadin, true)) {
                $situacao = $this->leitor->situacao([$chave => $linha['bloco']], $chave);
                $divida = match ($situacao) {
                    LeitorResultados::POSITIVA => ['nada' => false, 'valor' => Dinheiro::lerReais($linha['bloco']['valor_total'] ?? null)],
                    LeitorResultados::NEGATIVA => ['nada' => true],
                    default => null,
                };
            }
            if ($divida === null) {
                continue;
            }
            $respondeu = true;
            if ($divida['nada']) {
                $nadas[] = $chave;
                if ($chave === 'pgfn_devedores') {
                    $uniao = 0;
                }

                continue;
            }
            $bloco = $linha['bloco'];
            $lista = $bloco['registros'] ?? $bloco['protestos'] ?? (isset($bloco['data_protesto']) ? [$bloco] : []);
            $debitos = [];
            foreach (array_filter((array) $lista, 'is_array') as $grupo) {
                foreach (array_filter((array) ($grupo['debitos'] ?? [$grupo]), 'is_array') as $registro) {
                    $debitos[] = $registro + ['descricao' => $grupo['descricao'] ?? null];
                }
            }
            if ($debitos === []) {
                $debitos[] = ['valor' => $divida['valor'], 'situacao' => $bloco['situacao'] ?? null];
            }
            $daUniao = [];
            foreach ($debitos as $i => $r) {
                $credor = $r['credor'] ?? $r['nome_credor'] ?? null;
                $credor = is_string($credor) && filled($credor) ? $credor : null;
                $situacao = $r['situacao'] ?? $r['tipo_situacao'] ?? $r['status'] ?? null;
                $pago = ($r['pago'] ?? false) === true || ($r['cancelado'] ?? false) === true
                    || in_array(Str::slug((string) $situacao), ['pago', 'paga', 'cancelado', 'cancelada', 'liquidado', 'liquidada', 'quitado', 'quitada'], true);
                if ($situacao === null && $pago) {
                    $situacao = ($r['cancelado'] ?? false) === true ? 'Cancelado' : 'Pago';
                }
                $repetido = $chave === 'protestos' && $temUniao
                    && preg_match('/^(?:pgfn|(?:procuradoria geral da )?fazenda nacional|uniao fazenda nacional|pgfn fazenda nacional)(?: pgfn)?$/', Str::slug((string) $credor, ' '));
                $valor = Dinheiro::lerReais($r['valor_protestado'] ?? $r['valor_divida'] ?? $r['normalizado_valor_atualizado']
                    ?? $r['normalizad_valor_atualizado'] ?? $r['valor_atualizado'] ?? $r['valor'] ?? $r['total'] ?? null);
                $data = TextoComprovante::data($r['data_protesto'] ?? $r['data_inscricao'] ?? $r['desde'] ?? $r['inscrita_em'] ?? $r['data_informacao'] ?? null);
                // O CADIN pode listar a mesma inscrição da dívida ativa. Só soma quando ela deu Nada Consta ou quando é a única fonte com valor.
                $repete = ['cadin_nacional' => 'pgfn_devedores', 'sefaz_sp_cadin' => 'pge_sp_divida_ativa'][$chave] ?? null;
                $fora_do_total = $repete !== null && ! in_array($repete, $nadas, true) && array_diff_key($porFonte, [$chave => 0]) !== [];
                $soma = ! $pago && ! $repetido && $valor !== null && ! $fora_do_total;
                if ($soma) {
                    $porFonte[$chave] = ($porFonte[$chave] ?? 0) + $valor;
                }
                if ($chave === 'pgfn_devedores' && ! $pago) {
                    $temUniao = true;
                    // A Lista de Devedores traz os débitos em cobrança. Parcelados e suspensos
                    // publicados à parte ficam fora dos efeitos.
                    $aberta = ! preg_match('/suspens|parcelad|garantid/i', (string) ($r['tipo_situacao'] ?? $situacao));
                    $uniaoAberta = $uniaoAberta || $aberta;
                    $daUniao[] = $valor;
                }
                $nome = $r['cartorio'] ?? $credor ?? $r['receita'] ?? $r['descricao'] ?? DividaEstudio::orgao($r) ?? $r['origem'] ?? null;
                $itens[] = ['id' => $chave.'-'.$linha['resultado_id'].'-'.$i, 'titulo' => $nome ?? $linha['titulo'],
                    // Sem nome próprio, a tela identifica o registro pela data, e não pelo nome da fonte.
                    'sem_nome' => $nome === null, 'dia' => $data, 'lugar' => DividaEstudio::lugar($r), 'consultado_em' => TextoComprovante::data($linha['consultado_em'] ?? null),
                    'fonte' => $chave, 'origem' => $linha['origem'], 'valor' => $valor,
                    'data' => $data === null ? null : substr($data, 6).'-'.substr($data, 3, 2), 'situacao' => $situacao,
                    'soma' => $soma, 'fora' => $pago ? 'pago' : ($repetido ? 'repetido' : null), 'fora_do_total' => $fora_do_total, 'url' => $linha['detalhes_url']] + DividaEstudio::pendencias($r);
            }
            if ($chave === 'pgfn_devedores') {
                $uniao = ! $daUniao ? 0 : (in_array(null, $daUniao, true) ? null : round(array_sum($daUniao), 2));
            }
        }
        if (! $respondeu) {
            return null;
        }
        if ($uniaoAberta) {
            $efeitos[] = ['bom' => false, 'texto' => 'A CND Federal pode sair positiva enquanto a dívida com a União estiver aberta.', 'categoria' => 'certidoes'];
            foreach ($donas as $imovel) {
                $efeitos[] = ['bom' => false, 'texto' => "Se vender {$imovel} agora, a União pode contestar a venda.", 'categoria' => 'bens'];
            }
        }
        // Protesto sem credor pode ser a própria dívida ativa: com as duas fontes não há total seguro.
        $incerto = (isset($porFonte['pgfn_devedores']) || isset($porFonte['pge_sp_divida_ativa'])) && isset($porFonte['protestos']);
        $total = $incerto ? null : round(array_sum($porFonte), 2);

        return compact('total', 'uniao', 'itens', 'efeitos');
    }

    private function credito(array $ficha, array $recentes, array $respondidas, array $processos, bool $pj, ?float $uniao): ?array
    {
        $boaVista = $pj ? 'credito_score_pj' : 'credito_score_pf';
        $alternativa = $pj ? 'credito_score_pf' : 'credito_score_pj';
        if (! isset($recentes[$boaVista]) && isset($recentes[$alternativa])) {
            $boaVista = $alternativa;
        }
        $fontes = ['boavista' => $boaVista, 'serasa' => 'serasa', 'quod' => 'quod_restritivo_acoes'];
        $blocos = $origensScore = [];
        foreach ($fontes as $base => $fonte) {
            $linha = $recentes[$fonte] ?? null;
            if ($linha === null) {
                continue;
            }
            $bloco = self::respondeu($linha) ? $linha['bloco'] : ['status_consulta' => 'INDISPONIVEL'];
            $origemScore = $respondidas[$fonte] ?? null;
            if ($linha['estado'] === 'Consultado' && isset($linha['credito']['score'])
                && in_array(Str::upper($linha['bloco']['status'] ?? ''), ['INDETERMINADO', 'INDETERMINADA'], true)) {
                $origemScore = $linha;
            }
            $origensScore[$base] = $origemScore;
            $blocos[$fonte] = ['bloco' => $bloco + Arr::only($origemScore['bloco'] ?? [], [
                'score', 'score_faixa', 'score_motivo', 'escala', 'score_minimo', 'score_maximo',
            ])];
        }

        $protestos = match (true) {
            ! isset($recentes['protestos']) => 'falta',
            self::respondeu($recentes['protestos']) && isset($recentes['protestos']['divida']) => 'respondeu',
            default => 'falha',
        };
        $renda = Dinheiro::lerReais($respondidas['renda_presumida']['bloco']['renda_presumida'] ?? null);
        if ($blocos === [] && $renda === null && $protestos === 'falta') {
            return null;
        }

        $resultado = CreditoReunido::montar($blocos, incluirSemBases: true);
        $bases = $scores = [];
        foreach ($resultado['bases'] as $dados) {
            $base = $dados['chave'];
            $nome = $dados['nome'];
            $fonte = $fontes[$base];
            if (! FonteSensivel::visivelNoEstudio($fonte)) {
                continue;
            }
            $estado = $dados['consultada'] ? ($dados['respondeu'] ? 'respondeu' : 'falha') : 'falta';
            $bases[] = compact('base', 'nome', 'fonte', 'estado') + ['quantidade' => $dados['quantidade'], 'url' => $recentes[$fonte]['detalhes_url'] ?? null];
            if ($dados['score'] === null) {
                continue;
            }
            ['valor' => $valor, 'faixa' => $faixa, 'motivo' => $motivo, 'escala' => $escala] = $dados['score'];
            // A Boa Vista devolve só o número. A escala dela é de 0 a 1.000, a mesma dos cortes do parecer de locação.
            if ($escala === null && $base === 'boavista' && $valor >= 0 && $valor <= 1000) {
                $escala = ['minimo' => 0, 'maximo' => 1000];
            }
            $minimo = $escala['minimo'] ?? null;
            $maximo = $escala['maximo'] ?? null;
            $zona = $minimo === 0 && $maximo === 1000
                ? match (ParecerLocacao::faixaScore($valor, null)) {
                    'alto' => 'baixo', 'intermediaria' => 'medio', 'ok' => 'bom', default => null,
                } : null;
            $origem = $origensScore[$base];
            $scores[] = compact('base', 'nome', 'fonte', 'valor', 'minimo', 'maximo', 'faixa', 'motivo', 'zona')
                + ['data' => TextoComprovante::data($origem['consultado_em']), 'url' => $origem['detalhes_url']];
        }

        $score = $scores[0] ?? null;
        $zona = $score['zona'] ?? null;
        $faixa = $score['faixa'] ?? null;
        $origem = $origensScore[$score['base'] ?? ''] ?? null;
        $maximoLegado = $origem['bloco']['score_maximo'] ?? $respondidas[$boaVista]['bloco']['score_maximo'] ?? null;
        $negativacoes = max($resultado['quantidade'], ...array_column($resultado['bases'], 'quantidade'));
        $negativacoes = $negativacoes === 0 && ! $resultado['nada'] ? null : $negativacoes;
        $neg = $respondidas[$boaVista]['credito']['negativacoes'] ?? null;
        $desde = collect($neg['registros'] ?? [])->pluck('inclusao')->map(TextoComprovante::data(...))->filter()
            ->sortBy(TextoComprovante::ordemData(...))->first();
        $reunido = isset($ficha['credito_reunido']);
        $valorBoaVista = $resultado['bases'][0]['respondeu'] ? ($neg['valor'] ?? null) : null;
        $negativado = $negativacoes > 0 ? ($reunido ? $resultado['total'] : null) ?: $valorBoaVista : null;

        return ['score' => $score['valor'] ?? null, 'maximo' => $score['maximo'] ?? (is_numeric($maximoLegado) ? (int) $maximoLegado : null),
            'faixa' => $faixa, 'atencao' => filled($faixa) ? (bool) preg_match('/baix|ruim|regular|médio|alto risco|risco alto/iu', $faixa)
                : in_array(ParecerLocacao::faixaScore($score['valor'] ?? null, null), ['alto', 'intermediaria'], true),
            'biro' => $reunido ? ($score['nome'] ?? null) : ($origem['origem'] ?? null), 'renda' => $renda,
            'renda_origem' => $renda !== null ? $respondidas['renda_presumida']['origem'] : null,
            'desde' => $desde, 'divida_uniao' => $uniao, 'itens' => $this->itensCredito($resultado['dividas'], $processos)]
            + compact('negativacoes', 'negativado', 'zona', 'scores', 'bases', 'protestos');
    }

    private function itensCredito(array $dividas, array $processos): array
    {
        $porCredor = $itens = [];
        foreach ($processos as $processo) {
            if ($processo['lado'] === 're' && ($chave = MesmoCredor::chave($processo['contra'])) !== null) {
                $porCredor[$chave] = ($porCredor[$chave] ?? 0) + 1;
            }
        }
        foreach ($dividas as $divida) {
            ['credor' => $credor, 'valor' => $valor, 'data' => $data, 'bases' => $bases] = $divida;
            if ($credor === null) {
                continue;
            }
            $id = 'neg-'.count($itens);
            $sai_em = DataBr::parse($data)?->addYearsNoOverflow(5)->format('d/m/Y');
            $itens[] = compact('id', 'credor', 'valor', 'data', 'sai_em', 'bases')
                + ['processos' => $porCredor[MesmoCredor::chave($credor) ?? ''] ?? 0];
        }

        return $itens;
    }

    private function processos(array $leitura): array
    {
        ['itens' => $todos, 'tribunais' => $tribunais, 'falhas' => $falhas, 'valores' => $ativos] = $leitura;
        if ($tribunais === []) {
            return [null, 0];
        }

        $zero = ['total' => 0, 're' => 0, 'autora' => 0, 'ativos' => 0];
        $ufs = array_fill_keys(Uf::TODAS, ['estado' => 'nao', 'consultado_em' => null] + $zero + ['tribunais' => []]);
        $sem_uf = [];
        $contagem = function (array $ids) use ($todos, $zero) {
            $conta = $zero;
            foreach ($ids as $id => $presente) {
                $p = $todos[$id];
                $conta['total']++;
                $conta['re'] += (int) ($p['lado'] === 're');
                $conta['autora'] += (int) ($p['lado'] === 'autora');
                $conta['ativos'] += (int) $p['ativo'];
            }

            return $conta;
        };
        $porUf = [];
        $semNumero = 0;
        foreach ($tribunais as $t) {
            $t['uf'] = $this->ufDoTribunal($t['sigla']);
            $conta = $contagem($t['ids']);
            $extra = $t['extra'];
            $conta['total'] += $extra;
            $semNumero += $extra;
            $item = Arr::only($t, ['nome', 'chave', 'url']) + $conta;
            if ($t['uf'] === null) {
                $sem_uf[] = $item;

                continue;
            }
            $uf = $t['uf'];
            $ufs[$uf]['tribunais'][] = $item;
            if (TextoComprovante::ordemData($t['em']) > TextoComprovante::ordemData($ufs[$uf]['consultado_em'])) {
                $ufs[$uf]['consultado_em'] = $t['em'];
            }
            $ufs[$uf]['estado'] = match (true) {
                $conta['total'] > 0 || $t['positivo'] || $ufs[$uf]['estado'] === 'tem' => 'tem',
                $t['falhou'] || $ufs[$uf]['estado'] === 'sem' => 'sem',
                default => 'nada',
            };
            $porUf[$uf]['ids'] = ($porUf[$uf]['ids'] ?? []) + $t['ids'];
            $porUf[$uf]['extra'] = ($porUf[$uf]['extra'] ?? 0) + $extra;
        }
        foreach ($porUf as $uf => $grupo) {
            $conta = $contagem($grupo['ids']);
            $conta['total'] += $grupo['extra'];
            $ufs[$uf] = array_replace($ufs[$uf], $conta);
        }
        $conta = $contagem(array_fill_keys(array_keys($todos), true));
        $conta['total'] += $semNumero;
        $valores = array_filter($ativos, fn ($id) => $todos[$id]['lado'] === 're', ARRAY_FILTER_USE_KEY);

        return [$conta + ['sem_lado' => $conta['total'] - $conta['re'] - $conta['autora'],
            'valor_re_ativos' => $valores !== [] && ! in_array(null, $valores, true) ? round(array_sum($valores), 2) : null, 'ufs' => $ufs, 'sem_uf' => $sem_uf], $falhas];
    }

    private function ufDoTribunal(?string $sigla): ?string
    {
        if ($sigla && preg_match('/^tjm?([a-z]{2})$/', $sigla, $m) && in_array($uf = strtoupper($m[1]), Uf::TODAS, true)) {
            return $uf;
        }

        if ($sigla && preg_match('/^trf([1-6])$/', $sigla, $m)) {
            $ufs = TribunalCnj::ufs('4.0'.$m[1]);

            return count($ufs) === 1 ? $ufs[0] : null;
        }

        return match ($sigla) {
            'tjdft' => 'DF',
            'trt1' => 'RJ', 'trt2', 'trt15' => 'SP', 'trt3' => 'MG', 'trt4' => 'RS', 'trt5' => 'BA', 'trt6' => 'PE',
            'trt7' => 'CE', 'trt9' => 'PR', 'trt12' => 'SC', 'trt13' => 'PB', 'trt16' => 'MA', 'trt17' => 'ES', 'trt18' => 'GO',
            'trt19' => 'AL', 'trt20' => 'SE', 'trt21' => 'RN', 'trt22' => 'PI', 'trt23' => 'MT', 'trt24' => 'MS',
            default => null,
        };
    }

    private function certidoes(int $conta, string $documento, array $linhas, array $historico): ?array
    {
        $regionais = $this->certidoesPorLugar($historico);
        $certidoes = [];
        $arquivo = Certidao::where('user_id', $conta)
            ->whereRaw(Documento::sqlChave('alvo_documento').' = ?', [$documento])
            ->with('lote:id,user_id')->orderByDesc('emitida_em')->orderByDesc('id')->get();
        foreach ($arquivo as $certidao) {
            $chave = $certidao->tipo;
            if (! FonteSensivel::visivelNoEstudio($chave) || isset($certidoes[$chave]) || isset($regionais[$chave])) {
                continue;
            }
            $path = (string) $certidao->arquivo_path;
            $pdf = filled($path) && str_starts_with($path, 'comprovantes/'.$conta.'/') && ! str_contains($path, '..')
                ? route('app.arquivos.download', $this->arquivos->identificador($path)) : null;
            $url = (int) $certidao->lote?->user_id === $conta
                ? route('app.consulta.lote.show', ['id' => $certidao->consulta_lote_id]).'?fonte='.rawurlencode($chave) : null;
            $certidoes[$chave] = ['id' => $certidao->id, 'titulo' => NomeFonte::de($chave) ?? $chave,
                'orgao' => $certidao->orgao ?: $chave] + compact('pdf', 'url', 'chave')
                + $this->validadeDaCertidao($certidao->status ?: 'Emitida', $certidao->emitida_em, $certidao->valida_ate);
        }
        foreach (array_diff_key($linhas, $certidoes, $regionais) as $chave => $l) {
            if (FamiliaEstudio::daFonte($chave) !== 'certidoes') {
                continue;
            }
            $emissao = ($l['bloco']['status'] ?? null) === CertidaoBadge::STATUS_EM_ANDAMENTO
                || ($l['bloco']['status_consulta'] ?? null) === 'EM_EMISSAO';
            $estado = $l['estado'] === 'Consulta em andamento' || $emissao ? 'vai' : 'nao';
            $rotulo = $estado === 'vai' ? 'Em Emissão' : 'Sem Resposta';
            if (self::respondeu($l) && ($l['resultado_rotulo'] ?? null)) {
                $rotulo = $l['resultado_rotulo'];
                $estado = ($l['indicador']['estado'] ?? null) === 'irregular' ? 'at' : $this->estadoCertidao($rotulo);
            }
            $certidoes[$chave] = ['id' => $chave, 'titulo' => $l['titulo'], 'orgao' => $l['origem'], 'emitida_em' => null,
                'valida_ate' => null, 'dias' => null, 'prazo' => null, 'pdf' => null, 'url' => $l['detalhes_url']] + compact('estado', 'rotulo', 'chave');
        }
        $certidoes = array_merge(array_values($certidoes), ...array_map('array_values', array_values($regionais)));
        foreach ($certidoes as &$c) {
            $c['situacao'] = match ($c['estado']) {
                // A positiva vencida continua positiva. A negativa vencida só pede outra.
                'at' => $c['dias'] !== null && $this->estadoCertidao($c['rotulo']) === 'ok' ? 'vence_logo' : 'positiva',
                'vai' => 'emissao', 'nao' => 'sem_resposta',
                default => $c['dias'] !== null && $c['dias'] < 0 ? 'vencida' : 'em_dia',
            };
        }
        unset($c);
        $ordem = ['at' => 0, 'nao' => 1, 'vai' => 2, 'ok' => 3];
        usort($certidoes, fn ($a, $b) => [$ordem[$a['estado']], $a['dias'] ?? PHP_INT_MAX] <=> [$ordem[$b['estado']], $b['dias'] ?? PHP_INT_MAX]);

        return $certidoes ?: null;
    }

    /** A tabela de certidões guarda só a última de cada tipo. As por estado e município vêm das próprias consultas. */
    private function certidoesPorLugar(array $historico): array
    {
        $lugares = [];
        foreach ($historico as $l) {
            $chave = $l['chave'];
            $uf = $l['bloco']['uf'] ?? null;
            if (! in_array($chave, ['cnd_estadual', 'cnd_municipal'], true) || ! is_string($uf) || $uf === '') {
                continue;
            }
            $municipio = $chave === 'cnd_municipal' ? ($l['bloco']['municipio'] ?? null) : null;
            $lugar = ($municipio ? Str::title(mb_strtolower($municipio)).'/' : '').strtoupper($uf);
            $emitida = self::respondeu($l) && filled($l['bloco']['status'] ?? null);
            // A resposta mais recente vale. A tentativa que falhou só aparece quando não há nenhuma.
            if (isset($lugares[$chave][$lugar]) && ($lugares[$chave][$lugar]['emitida'] || ! $emitida)) {
                continue;
            }
            $lugares[$chave][$lugar] = compact('emitida', 'uf', 'municipio') + ['linha' => $l];
        }
        foreach ($lugares as $chave => $porLugar) {
            foreach ($porLugar as $lugar => ['emitida' => $emitida, 'uf' => $uf, 'municipio' => $municipio, 'linha' => $l]) {
                $emissao = DataBr::parse((string) ($l['bloco']['emissao_data'] ?? '')) ?? DataBr::parse((string) TextoComprovante::data($l['consultado_em']));
                $validade = DataBr::parse((string) ($l['bloco']['data_validade'] ?? ''));
                $dias = config("certidoes.validade_default_dias.{$chave}");
                $validade ??= $emissao && is_numeric($dias) ? $emissao->copy()->addDays((int) $dias) : null;
                $lugares[$chave][$lugar] = ['id' => $chave.'-'.$lugar, 'titulo' => $l['titulo'].', '.$lugar, 'orgao' => $l['origem'],
                    'pdf' => $emitida && empty($l['comprovante_estado']) && ! empty($l['bloco']['comprovante_arquivo']) ? $l['comprovante_url'] : null,
                    'url' => $l['detalhes_url']] + compact('chave', 'uf', 'municipio')
                    + ($emitida ? $this->validadeDaCertidao((string) $l['bloco']['status'], $emissao, $validade)
                        : ['estado' => 'nao', 'rotulo' => 'Sem Resposta', 'emitida_em' => null, 'valida_ate' => null, 'dias' => null, 'prazo' => null]);
            }
        }

        return $lugares;
    }

    private function validadeDaCertidao(string $rotulo, ?CarbonInterface $emitida, ?CarbonInterface $validade): array
    {
        $estado = $this->estadoCertidao($rotulo);
        if ($estado === 'nao') {
            $rotulo = Str::title(CertidaoBadge::classificar($rotulo)['label']);
            $validade = null;
        }
        $dias = $validade ? (int) today()->diffInDays($validade->copy()->startOfDay(), false) : null;

        return ['estado' => $estado === 'ok' && $dias !== null && $dias >= 0 && $dias <= 15 ? 'at' : $estado, 'rotulo' => $rotulo, 'dias' => $dias,
            'prazo' => $emitida && $validade ? (int) $emitida->copy()->startOfDay()->diffInDays($validade->copy()->startOfDay(), false) : null,
            'emitida_em' => $emitida?->format('d/m/Y'), 'valida_ate' => $validade?->format('d/m/Y')];
    }

    /** A certidão que a origem não conseguiu emitir não acusa nem libera ninguém. */
    private function estadoCertidao(string $rotulo): string
    {
        return match (CertidaoBadge::classificar($rotulo)['hex']) {
            CertidaoBadge::HEX_IRREGULAR => 'at',
            CertidaoBadge::HEX_INDETERMINADO, CertidaoBadge::HEX_NEUTRO, CertidaoBadge::HEX_NAO_ENCONTRADA => 'nao',
            default => 'ok',
        };
    }

    private function integridade(array $linhas, array $empresas): ?array
    {
        $listas = [];
        foreach ($linhas as $chave => $l) {
            if ($chave === 'pep_cgu' || ! SancaoEstudio::ehFonte($chave)) {
                continue;
            }
            $respondeu = self::respondeu($l);
            $situacao = $this->leitor->situacao([$chave => $l['bloco']], $chave);
            $sancao = $l['sancao'] ?? null;
            $negativa = $situacao === LeitorResultados::NEGATIVA && ! empty($l['bloco']);
            if ($respondeu && in_array($chave, ['certidao_tcu', 'cgu_cnc', 'cgu_cnc_agente_publico'], true) && $sancao !== null) {
                foreach ($sancao['registros'] as $base) {
                    [$estado, $rotulo] = $base['selo'];
                    $listas[] = ['nome' => $base['titulo'], 'orgao' => $base['tipo'] ?: $l['origem'],
                        'data' => TextoComprovante::data($l['consultado_em']), 'estado' => $estado, 'rotulo' => $rotulo, 'url' => $l['detalhes_url']];
                }

                continue;
            }

            [$estado, $rotulo] = match (true) {
                $respondeu && ($sancao['total'] ?? 0) > 0 => ['at', $sancao['selo'][1] ?? 'Consta'],
                $respondeu && $negativa => ['ok', 'Nada Consta'],
                default => ['nao', 'Sem Resposta'],
            };
            $listas[] = ['nome' => $l['titulo'], 'orgao' => $l['origem'], 'data' => TextoComprovante::data($l['consultado_em']),
                'estado' => $estado, 'rotulo' => $rotulo, 'url' => $l['detalhes_url']];
        }

        return $listas || $empresas ? compact('listas', 'empresas') : null;
    }
}
