<?php

namespace App\Services\Relatorios\Conhecer;

use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Cnpj;
use App\Support\Documento;

/**
 * Quem está por trás: segue os sócios empresa de cada empresa, pelo cadastro gratuito da Receita, até
 * chegar às pessoas. Empresa é identificada pela raiz (matriz e filiais têm o mesmo quadro). A fonte
 * não informa participação, então nada aqui diz quem manda. O que não foi visto deixa a cadeia
 * incompleta.
 */
class CadeiaSocietaria
{
    public const NIVEIS = 4;

    public const PESSOAS = 30;

    public const AVISO = 'Pessoas no fim da cadeia societária. A participação de cada uma precisa ser confirmada no contrato social.';

    /** Teto de idas novas à Receita por cadeia; ficha em cache não conta. */
    private const EMPRESAS_NOVAS = 30;

    /** A ordem é a precedência: com vários problemas, a cadeia informa o primeiro desta lista. */
    private const MOTIVOS = [
        'sem_socios' => 'A Receita não informa sócios desta empresa',
        'sem_resposta' => 'A Receita não respondeu sobre uma empresa sócia',
        'sem_cnpj' => 'Há empresa sócia sem CNPJ válido',
        'socia_sem_socios' => 'A Receita não informa sócios de uma empresa sócia',
        'sem_nome' => 'Há sócio sem nome no cadastro',
        'sem_tipo' => 'Há sócio que o cadastro não diz se é pessoa ou empresa',
        'exterior' => 'Sócio no exterior',
        'circulo' => 'Há empresas que são sócias umas das outras',
        'niveis' => 'Cadeia com mais de '.self::NIVEIS.' níveis',
        'pessoas' => 'Há mais de '.self::PESSOAS.' pessoas na cadeia',
    ];

    public function __construct(private FichaCadastralPublica $fichas) {}

    /**
     * @param  list<array<string,mixed>>  $qsa  quadro da empresa, no formato de `CadastroFonte`
     * @return array{pessoas: list<array{nome: string, tipo: string, mascara: ?string, qualificacao: ?string, entrada: ?string, caminho: list<string>, nivel: int}>, empresas: list<array{cnpj: string, nome: string, nivel: int, situacao: ?string}>, completa: bool, motivo: ?string, consultado_em: string}
     */
    public function montar(string $cnpj, string $razao, array $qsa): array
    {
        $raiz = substr(Documento::normalizar($cnpj), 0, 8);
        $pessoas = $empresas = $ligacoes = $falhas = [];
        $vistas = [$raiz => true];
        $quadros = [['raiz' => $raiz, 'caminho' => [$razao], 'qsa' => $qsa]];
        $limite = self::EMPRESAS_NOVAS;

        if ($qsa === []) {
            $falhas['sem_socios'] = true;
        }

        for ($nivel = 1; $quadros !== []; $nivel++) {
            $consultar = [];

            foreach ($quadros as $quadro) {
                foreach ($quadro['qsa'] as $socio) {
                    $nome = trim((string) ($socio['nome'] ?? ''));
                    $bruto = (string) ($socio['cpf_cnpj'] ?? '');
                    $documento = Documento::normalizar($bruto);
                    $mascara = ParticipacaoSocietaria::normalizarMascara($bruto) ?? ParticipacaoSocietaria::mascara($bruto);
                    $tipo = $socio['tipo'] ?? null;

                    if ($tipo === 'PJ' || ($tipo === null && $mascara === null && Cnpj::valido($documento))) {
                        $valido = Cnpj::valido($documento);
                        $chave = $valido ? substr($documento, 0, 8) : 'nome:'.NomeCanonico::normalizar($nome);
                        if ($valido) {
                            $ligacoes[$quadro['raiz']][$chave] = true;
                        } else {
                            $falhas['sem_cnpj'] = true;
                        }
                        if (isset($vistas[$chave])) {
                            continue;
                        }
                        $vistas[$chave] = true;
                        $empresas[$chave] = ['cnpj' => $documento, 'nome' => $nome, 'nivel' => $nivel, 'situacao' => null];

                        if ($valido && $nivel === self::NIVEIS) {
                            $falhas['niveis'] = true;
                        } elseif ($valido) {
                            $consultar[$chave] = ['cnpj' => $documento, 'caminho' => $quadro['caminho']];
                        }

                        continue;
                    }

                    if ($nome === '') {
                        $falhas['sem_nome'] = true;

                        continue;
                    }
                    if ($tipo === 'estrangeiro') {
                        $falhas['exterior'] = true;
                    } elseif ($tipo === null && $mascara === null) {
                        $falhas['sem_tipo'] = true;
                    }

                    // Largura primeiro: a primeira vez que a pessoa aparece é o caminho mais curto.
                    $pessoas[NomeCanonico::normalizar($nome).'|'.$mascara] ??= [
                        'nome' => $nome,
                        'tipo' => $tipo === 'estrangeiro' ? 'estrangeiro' : 'PF',
                        'mascara' => $mascara,
                        'qualificacao' => $socio['qualificacao'] ?? null,
                        'entrada' => $socio['data_entrada'] ?? null,
                        'caminho' => $quadro['caminho'],
                        'nivel' => $nivel,
                    ];
                }
            }

            $quadros = [];
            if ($consultar === []) {
                continue;
            }
            $respostas = $this->fichas->respostasDeMuitas(array_column($consultar, 'cnpj'), $limite);

            foreach ($consultar as $chave => $empresa) {
                $resposta = $respostas[$empresa['cnpj']] ?? null;
                if (($resposta['status'] ?? null) !== 'sucesso') {
                    $falhas['sem_resposta'] = true;

                    continue;
                }
                $dados = (array) ($resposta['dados'] ?? []);
                $nome = $empresas[$chave]['nome'] ?: (string) ($dados['razao_social'] ?? Cnpj::formatar($empresa['cnpj']));
                $empresas[$chave]['nome'] = $nome;
                $empresas[$chave]['situacao'] = $dados['situacao_cadastral'] ?? null;

                if (empty($dados['qsa'])) {
                    $falhas['socia_sem_socios'] = true;

                    continue;
                }
                $quadros[] = ['raiz' => $chave, 'caminho' => [...$empresa['caminho'], $nome], 'qsa' => $dados['qsa']];
            }
        }

        if ($this->temCirculo($ligacoes)) {
            $falhas['circulo'] = true;
        }
        if (count($pessoas) > self::PESSOAS) {
            $falhas['pessoas'] = true;
        }
        $motivo = array_values(array_intersect_key(self::MOTIVOS, $falhas))[0] ?? null;

        return [
            'pessoas' => array_slice(array_values($pessoas), 0, self::PESSOAS),
            'empresas' => array_values($empresas),
            'completa' => $motivo === null,
            'motivo' => $motivo,
            'consultado_em' => now()->toIso8601String(),
        ];
    }

    /**
     * Alguma empresa é sócia de si mesma, direta ou indiretamente? Chegar à mesma empresa por dois
     * caminhos não é círculo.
     *
     * @param  array<array-key, array<array-key, true>>  $ligacoes  raiz => raízes das sócias
     */
    private function temCirculo(array $ligacoes): bool
    {
        // Poda quem não tem sócia empresa ainda ligada; o que sobra está preso num círculo.
        do {
            $antes = count($ligacoes);
            $ligacoes = array_filter($ligacoes, fn (array $socias) => array_intersect_key($socias, $ligacoes) !== []);
        } while (count($ligacoes) < $antes);

        return $ligacoes !== [];
    }
}
