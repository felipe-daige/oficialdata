<?php

namespace App\Services\Investigacao;

use App\Models\Pessoa;
use App\Support\DataInformada;
use App\Support\Documento;
use App\Support\Uf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Documento de identidade e dados civis de um CPF, guardados na ficha da pessoa para ninguém redigitar (Felipe,
 * 31/12/2026). Mora em `pessoas.identificacao`, cifrado e POR CONTA.
 *
 * Nunca em `priv_cpf_cadastro`: aquela tabela tem uma linha por CPF para todas as contas, e o RG que um cliente
 * digita não pode aparecer para outro.
 *
 * Dois grupos: `informado` (a pessoa digitou, o mais novo vence) e `fonte` (uma consulta devolveu). O informado
 * sempre vence a fonte. Apagar a pessoa apaga tudo.
 */
class IdentificacaoDaPessoa
{
    /** Campo do POST da consulta => rótulo na ficha, na ordem da tela. */
    public const CAMPOS = [
        'nome_mae' => 'Mãe',
        'nome_pai' => 'Pai',
        'rg' => 'RG',
        'rg_digito' => 'Dígito do RG',
        'orgao_expedidor' => 'Órgão expedidor',
        'uf_rg' => 'UF do RG',
        'rg_expedicao' => 'Expedição do RG',
        'cin_expedicao' => 'Expedição da CIN',
        'genero' => 'Gênero',
        'estado_civil' => 'Estado civil',
        'nacionalidade' => 'Nacionalidade',
        'uf_nascimento' => 'UF de nascimento',
        'titulo_eleitoral' => 'Título eleitoral',
    ];

    /**
     * O nascimento digitado na ficha. Fica fora de `CAMPOS` porque a consulta usa `birthdate`, do perfil do CPF,
     * onde a data da Receita corrige a digitada.
     */
    public const SO_DA_FICHA = ['nascimento' => 'Nascimento'];

    /** Os rótulos que a tela de consulta oferece (`campos-consulta.js`). */
    private const ESTADOS_CIVIS = ['Solteiro', 'Casado', 'União Estável', 'Divorciado', 'Separado judicialmente', 'Viúvo', 'Concubino', 'Amasiado'];

    /** Guarda o que a pessoa digitou. Vazio não apaga o que já existe. Nunca derruba a consulta. */
    public function lembrar(int $conta, string $cpf, array $dados): void
    {
        $this->gravar($conta, $cpf, $dados, 'informado');
    }

    /** Guarda o que uma fonte devolveu, sem tocar no que a pessoa digitou. */
    public function aprender(int $conta, string $cpf, array $dados): void
    {
        $this->gravar($conta, $cpf, $dados, 'fonte');
    }

    /**
     * O que pré-preenche a próxima consulta, numa leitura só.
     *
     * @param  array<int, string>  $cpfs
     * @return array<string, array{informado: array<string, string>, fonte: array<string, string>}>
     */
    public function conhecidas(int $conta, array $cpfs): array
    {
        $cpfs = array_values(array_unique(array_filter(array_map(fn ($c) => Documento::normalizar((string) $c), $cpfs), fn ($c) => strlen((string) $c) === 11)));

        return $cpfs === [] ? [] : Pessoa::where('user_id', $conta)->whereIn('documento', $cpfs)->whereNotNull('identificacao')
            ->get(['id', 'documento', 'identificacao'])->mapWithKeys(fn (Pessoa $p) => [$p->documento => self::grupos($p)])->all();
    }

    /**
     * Para a ficha: só o que a pessoa digitou. O que veio de fonte aparece pela própria consulta, que respeita quais
     * fontes a conta pode ver. Os rótulos são os da fonte, para o valor cair na mesma linha. Data no formato brasileiro.
     *
     * @return list<array{campo: string, label: string, valor: string}>
     */
    public function daFicha(int $conta, string $cpf): array
    {
        $informado = $this->conhecidas($conta, [$cpf])[Documento::normalizar($cpf)]['informado'] ?? [];
        $itens = [];
        foreach (self::SO_DA_FICHA + self::CAMPOS as $campo => $label) {
            if (isset($informado[$campo])) {
                $itens[] = ['campo' => $campo, 'label' => $label, 'valor' => match (true) {
                    in_array($campo, ['nascimento', 'rg_expedicao', 'cin_expedicao'], true) => implode('/', array_reverse(explode('-', $informado[$campo]))),
                    $campo === 'genero' => mb_convert_case($informado[$campo], MB_CASE_TITLE),
                    default => $informado[$campo],
                }];
            }
        }

        return $itens;
    }

    private function gravar(int $conta, string $cpf, array $dados, string $grupo): void
    {
        $cpf = (string) Documento::normalizar($cpf);
        $novos = self::limpar($dados);
        if (strlen($cpf) !== 11 || $novos === [] || ! Documento::valido($cpf)) {
            return;
        }
        try {
            DB::transaction(function () use ($conta, $cpf, $novos, $grupo) {
                DB::table('pessoas')->insertOrIgnore(['user_id' => $conta, 'documento' => $cpf]);
                $pessoa = Pessoa::where(['user_id' => $conta, 'documento' => $cpf])->lockForUpdate()->firstOrFail();
                $grupos = self::grupos($pessoa);
                $antes = $grupos;
                $grupos[$grupo] = array_replace($grupos[$grupo], $novos);
                if ($grupos !== $antes) {
                    $pessoa->identificacao = $grupos;
                    $pessoa->save();
                }
            });
        } catch (\Throwable $e) {
            // A mensagem do banco traz os valores da consulta: só a classe do erro vai ao log.
            Log::warning('Falha ao guardar a identificação da pessoa', ['conta' => $conta, 'erro' => $e::class]);
        }
    }

    /** @return array{informado: array<string, string>, fonte: array<string, string>} */
    private static function grupos(Pessoa $pessoa): array
    {
        $d = (array) $pessoa->identificacao;

        return ['informado' => (array) ($d['informado'] ?? []), 'fonte' => (array) ($d['fonte'] ?? [])];
    }

    /** Só valor que a consulta aceitaria: lixo guardado voltaria no formulário para sempre. */
    private static function limpar(array $dados): array
    {
        $novos = [];
        foreach (array_keys(self::SO_DA_FICHA + self::CAMPOS) as $campo) {
            $valor = is_scalar($dados[$campo] ?? null) ? trim((string) $dados[$campo]) : '';
            $valor = $valor === '' ? '' : match ($campo) {
                'rg', 'rg_digito', 'titulo_eleitoral' => (string) preg_replace('/\D/', '', $valor),
                'nascimento', 'rg_expedicao', 'cin_expedicao' => (string) DataInformada::normalizar($valor),
                'uf_rg', 'uf_nascimento' => Uf::valida($valor) ? (string) Uf::normalizar($valor) : '',
                'genero' => match (mb_strtoupper(mb_substr($valor, 0, 1))) {
                    'M' => 'MASCULINO', 'F' => 'FEMININO', default => '',
                },
                'estado_civil' => self::estadoCivil($valor),
                default => mb_strlen($valor) >= 2 && preg_match('/\pL/u', $valor) ? mb_substr($valor, 0, 200) : '',
            };
            if ($valor !== '') {
                $novos[$campo] = $valor;
            }
        }

        return $novos;
    }

    /** "CASADO(A)" e "viúva" viram o rótulo da tela; o que não casa fica de fora. */
    private static function estadoCivil(string $valor): string
    {
        $raiz = fn (string $v) => mb_substr(\Illuminate\Support\Str::ascii(mb_strtolower($v)), 0, 4);

        return collect(self::ESTADOS_CIVIS)->first(fn (string $e) => $raiz($e) === $raiz($valor), '');
    }
}
