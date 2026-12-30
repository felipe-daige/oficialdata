<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaResultado;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\TelefoneBr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Uma linha legível da última resposta concluída, sem anexos nem o restante da ficha. */
final class AchadoEstudio
{
    public function __construct(private readonly EnderecoMaisProvavel $enderecos) {}

    public function daFonte(string $chave, array $bloco, ?string $resumo, ConsultaResultado $resultado): ?array
    {
        $status = self::texto($bloco['status']);
        $veredito = mb_strtoupper($status);
        $estado = mb_strtoupper(self::texto($bloco['status_consulta']));
        // Uma resposta técnica não autoriza concluir que nada consta.
        $incompletas = ['EM_EMISSAO', 'PENDENTE', 'EM ANDAMENTO', 'NAO_CONSULTADA', 'NÃO CONSULTADA', 'INDETERMINADO', 'AUTORIZACAO_PENDENTE'];
        $credito = CreditoEstudio::ehFonte($chave) ? CreditoEstudio::ler($bloco) : null;
        if (isset($credito['score'])) {
            $incompletas = array_diff($incompletas, ['INDETERMINADO']);
        }
        if (in_array($estado, $incompletas, true) || in_array($veredito, $incompletas, true)) {
            return null;
        }
        $nome = NomeFonte::de($chave);
        $total = $bloco['total'] ?? $bloco['_protestos'];
        $total = is_numeric($total) ? (int) $total : null;
        $certidao = self::ehCertidao($chave);
        $vazio = ['NAO_ENCONTRADO', 'NADA_ENCONTRADO', 'SEM_RESULTADOS', 'NAO_ENCONTRADA'];
        $negativa = $bloco['nada_consta'] || in_array($veredito, $vazio, true) || in_array($estado, $vazio, true)
            || in_array($veredito, ['NEGATIVA', 'NEGATIVO'], true)
            || ($total === 0 && ! in_array($veredito, ['POSITIVA', 'POSITIVO'], true));
        // A pesquisa prévia pode ter cartórios ainda em nova tentativa.
        if ($negativa && $bloco['provisorio']) {
            return null;
        }
        $linha = (array) $bloco['linha'];
        if ($credito !== null) {
            $rotulo = $nome;
            $valor = ($credito['negativacoes']['nada'] ?? false) ? null : $credito['destaque'];
            $total = $credito['negativacoes']['total'] ?? null;
        } elseif ($certidao && ($bloco['validade'] || preg_match('/^(POSITIV|NEGATIV|REGULAR|IRREGULAR)/', $veredito))) {
            // A certidão negativa emitida é, ela mesma, o documento encontrado.
            $validade = DataBr::formatar(self::texto($bloco['validade']));
            $rotulo = 'Certidão';
            $valor = trim(Str::before($nome, ' (').' '.mb_strtolower($status)).($validade ? ', válida até '.$validade : '');
        } elseif ($negativa) {
            $rotulo = $nome;
            $valor = null;
        } else {
            [$rotulo, $valor] = $this->primeiraLinha($chave, $bloco, $linha, $nome);
            if (! $valor && $total > 0 && (! $resumo || $resumo === 'Consulta positiva')) {
                $valor = $total.($total === 1 ? ' registro' : ' registros');
            }
            $valor = $valor ?: $resumo;
            if (! $valor && ! $estado && ! $status && ! $bloco['_status_fonte']) {
                return null;
            }
        }
        $data = $resultado->consultado_em ?? $resultado->created_at;
        if (is_string($bloco['em']) && $bloco['em'] !== '') {
            try {
                $data = Carbon::parse($bloco['em'])->utc();
            } catch (\Exception) {
                // Metadado legado inválido. Vale a data do resultado.
            }
        }

        return [
            'chave' => $chave, 'achou' => (bool) $valor, 'rotulo' => $rotulo,
            'resumo' => $valor ? Str::limit(preg_replace('/\s*[·—]\s*/u', ', ', $valor), 200) : 'Nada Consta',
            'data' => $data?->toIso8601String(),
            // Em contatos, só endereço e telefone contam. O bloco traz também e-mail, parente e outros registros.
            'total' => $chave === 'cadastro_quod' && is_array($bloco['_contatos'] ?? null)
                ? array_sum(array_intersect_key($bloco['_contatos'], array_flip(['endereço', 'endereco', 'telefone']))) : $total,
            // O total em reais que a própria fonte informou (`valor_total` ou `total_divida`), nunca uma soma nossa.
            'valor' => $credito !== null ? ($total > 0 ? $credito['negativacoes']['valor'] : null)
                : ($valor ? self::reais($bloco['valor_total'] ?? null) : null),
        ];
    }

    /** Número em reais, inclusive escrito "R$ 1.234,56". Zero, negativo ou texto livre não viram valor. */
    private static function reais(mixed $valor): ?float
    {
        if (is_string($valor)) {
            $valor = preg_replace('/[^\d,.-]/', '', $valor);
            // Com vírgula ou só com pontos de milhar ("1.234"), a grafia é a brasileira.
            $valor = str_contains($valor, ',') || preg_match('/^\d{1,3}(\.\d{3})+$/', $valor)
                ? str_replace(',', '.', str_replace('.', '', $valor)) : $valor;
        }

        return is_numeric($valor) && (float) $valor > 0 ? (float) $valor : null;
    }

    /**
     * O que casou na busca da lista de Casos (ListaCasosEstudio::buscaNosAchados), em uma linha:
     * "Rua das Acácias, 210, Campinas/SP", "Placa BRA2E19, Fiat Uno" ou "Matrícula 4521, 2º RI, SP".
     */
    public static function daBusca(array $achado): ?string
    {
        $valor = self::texto($achado['valor'] ?? null);
        $extra = (array) ($achado['extra'] ?? []);
        $texto = $valor === '' ? '' : match ($achado['campo'] ?? null) {
            'endereco' => $valor,
            'empresa' => self::juntar($valor, isset($extra['cnpj']) ? Documento::formatar(self::texto($extra['cnpj'])) : null),
            'cnpj' => self::juntar($extra['nome'] ?? null, Documento::formatar($valor)),
            'placa' => self::juntar('Placa '.mb_strtoupper($valor), $extra['modelo'] ?? null),
            'processo' => self::juntar('Processo '.$valor, $extra['classe'] ?? null),
            'matricula' => self::juntar('Matrícula '.$valor, $extra['cartorio'] ?? null, $extra['uf'] ?? null),
            default => '',
        };

        return $texto === '' ? null : Str::limit(preg_replace('/\s*[·—•]\s*/u', ', ', $texto), 200);
    }

    private static function ehCertidao(string $chave): bool
    {
        return (bool) preg_match('/^(cnd|certidao_|crf_fgts|ceat_trt|svma_certidao_ambiental|cetesb_cnd)/', $chave);
    }

    private function primeiraLinha(string $chave, array $b, array $linha, string $nome): array
    {
        if (in_array($chave, ['cadastro_quod', 'investigativa_cpf'], true)) {
            $b['enderecos'] = [$b['enderecos']];
            $endereco = $this->enderecos->lista([$chave => $b])[0] ?? null;
            if ($endereco) {
                return [$endereco['visto_em'] ? 'Endereço Mais Recente' : 'Endereço', $endereco['endereco']];
            }
            $telefone = self::texto($b['telefone']['numero'] ?? $b['telefone']);
            foreach ((array) $b['registros'] as $reg) {
                if (mb_strtolower(self::texto($reg['tipo'] ?? null)) === 'telefone') {
                    $telefone = self::texto($reg['contato'] ?? null);
                    break;
                }
            }
            if ($telefone) {
                return ['Telefone', TelefoneBr::formatar($telefone)];
            }
            if ($email = self::texto($b['email'])) {
                return ['E-mail', $email];
            }

            if ($parente = self::texto($b['parente']['nome'] ?? null)) {
                return ['Parente', $parente];
            }

            return ['Nome', self::texto($b['nome'])];
        }
        if (isset($linha['processo']) || isset($linha['numero_cnj']) || isset($linha['classe']) || isset($linha['classe_processual'])) {
            $classe = $linha['classe'] ?? $linha['classe_processual'] ?? $linha['processo'] ?? $linha['numero_cnj'] ?? null;
            $tribunal = Str::before($nome, ' /');
            if (preg_match('/([12])º grau/iu', $nome, $m)) {
                $tribunal .= ' '.$m[1].'º Grau';
            }

            return ['Processo', self::juntar($classe, $tribunal, self::dinheiro($linha['valor_causa'] ?? $linha['valor_da_causa'] ?? null))];
        }

        return match ($chave) {
            'cadastro' => ['Sócio', self::juntar($linha['nome'] ?? null, $linha['qualificacao'] ?? null)],
            'participacao_societaria' => ['Participação Societária', self::juntar($linha['razao_social'] ?? null,
                ! empty($linha['cnpj']) ? Documento::formatar(self::texto($linha['cnpj'])) : null)],
            'pesquisa_previa_bens' => ['Indício de Imóvel', self::juntar(isset($linha['matricula']) ? 'Matrícula '.self::texto($linha['matricula']) : null,
                $linha['cartorio'] ?? null, $linha['uf'] ?? null)],
            'historico_veicular' => ['Histórico Veicular', self::juntar($linha['marca_modelo'] ?? null, $linha['ano'] ?? null, $linha['placa'] ?? null)],
            'titular_telefone' => ['Titular da Linha', self::texto($b['nome'])],
            'protestos' => $linha
                ? ['Protesto', self::juntar($linha['cartorio'] ?? null, $linha['data_protesto'] ?? null,
                    self::dinheiro($linha['valor_protestado'] ?? $linha['valor'] ?? null))]
                : ['Total Protestado', self::dinheiro($b['valor_total'])],
            // O valor de uma CDA pode ser apenas uma parcela da dívida.
            'pgfn_devedores', 'pge_sp_divida_ativa' => $linha
                ? ['Dívida Ativa', self::juntar($linha['descricao'] ?? $linha['origem'] ?? $linha['tipo'] ?? null,
                    self::dinheiro($linha['total'] ?? $linha['normalizado_valor_atualizado'] ?? $linha['normalizad_valor_atualizado']
                        ?? $linha['valor_atualizado'] ?? $linha['valor'] ?? null))]
                : ['Dívida Ativa Total', self::dinheiro($b['valor_total'])],
            'cadastro_pf', 'renda_presumida' => [$nome, null],
            // O nome no registro é o da própria pessoa: vale quantos registros há.
            'ceis', 'cnep', 'cepim', 'improbidade', 'leniencia', 'ceaf' => [$nome, null],
            default => [$nome, self::juntar($linha['nome'] ?? $linha['descricao'] ?? $linha['razao_social'] ?? $b['situacao'] ?? $b['nome'])],
        };
    }

    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }

    private static function juntar(mixed ...$partes): string
    {
        return implode(', ', array_filter(array_map(self::texto(...), $partes)));
    }

    private static function dinheiro(mixed $valor): string
    {
        return is_numeric($valor) ? 'R$ '.number_format((float) $valor, 2, ',', '.') : self::texto($valor);
    }
}
