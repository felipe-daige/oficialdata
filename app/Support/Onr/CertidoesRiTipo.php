<?php

namespace App\Support\Onr;

use App\Support\Documento;
use Illuminate\Support\Str;

/**
 * Catálogo das certidões por tipo do RI Digital (Certidão Digital), espelho do catálogo FECHADO do robô
 * (`docker/rpa-onr/src/onr/ridigital/certidao-tipos.js`, `PARES`). Medição e prova ao vivo de 01/12/2026:
 * docs/provedores/onr/produtos-novos.md. O robô revalida tudo; aqui a validação serve à tela e ao escopo.
 */
final class CertidoesRiTipo
{
    /** chave do produto → tipo do `ddlTipoCertidao` e as formas de pedir, na ordem da tela. */
    public const PRODUTOS = [
        'registradores_certidao_onus' => ['tipo' => '6', 'nome' => 'Certidão de ônus e alienações', 'pedidos' => ['4', '5']],
        'registradores_certidao_vintenaria' => ['tipo' => '2', 'nome' => 'Certidão vintenária', 'pedidos' => ['4', '5']],
        'registradores_certidao_transcricao' => ['tipo' => '4', 'nome' => 'Certidão de transcrição', 'pedidos' => ['5']],
        'registradores_documento_arquivado' => ['tipo' => '7', 'nome' => 'Certidão de documento arquivado', 'pedidos' => ['4', '10', '11']],
        'registradores_certidao_propriedade' => ['tipo' => '1', 'nome' => 'Certidão de propriedade (positiva ou negativa)', 'pedidos' => ['6']],
        'registradores_certidao_pacto' => ['tipo' => '5', 'nome' => 'Certidão de pacto antenupcial', 'pedidos' => ['7', '8']],
        'registradores_certidao_condominio' => ['tipo' => '8', 'nome' => 'Certidão de convenção de condomínio', 'pedidos' => ['12', '11']],
        'registradores_certidao_livro3_garantias' => ['tipo' => '9', 'nome' => 'Certidão de garantias (Livro 3)', 'pedidos' => ['6', '11']],
        'registradores_certidao_livro3_auxiliar' => ['tipo' => '10', 'nome' => 'Certidão de outros registros (Livro 3)', 'pedidos' => ['6', '11']],
        'registradores_certidao_situacao_juridica' => ['tipo' => '21', 'nome' => 'Certidão da situação jurídica atualizada do imóvel', 'pedidos' => ['4']],
        'registradores_certidao_agronegocio' => ['tipo' => '22', 'nome' => 'Certidão do agronegócio', 'pedidos' => ['15', '11']],
        // 03/12/2026: telas medidas e preço ao vivo (R$ 0) no 1º RI de Florianópolis e no de Palmas. Fechadas pela
        // trava `fechadas` até o OK do Felipe.
        'registradores_certidao_quesitos' => ['tipo' => '13', 'nome' => 'Certidão por quesitos', 'pedidos' => ['4', '5', '11']],
        'registradores_certidao_negativa_penhor' => ['tipo' => '14', 'nome' => 'Certidão negativa de penhor', 'pedidos' => ['6', '11']],
        // Com os documentos do cliente ({@see AnexosOnr}); preço ao vivo com anexo de teste em 03/12/2026 (R$ 0).
        'registradores_certidao_usucapiao' => ['tipo' => '16', 'nome' => 'Certidão para fins de usucapião', 'pedidos' => ['13']],
    ];

    public const PEDIDOS = [
        '4' => 'Número da matrícula', '5' => 'Número da transcrição', '6' => 'Nome e CPF ou CNPJ', '7' => 'Número do registro',
        '8' => 'Nome dos cônjuges', '10' => 'Número do protocolo', '11' => 'Registro no Livro 3', '12' => 'Nome do condomínio',
        '13' => 'Com os documentos da usucapião', '15' => 'Busca de garantias',
    ];

    public const ROTULOS = [
        'matricula' => 'Matrícula', 'transcricao' => 'Transcrição', 'ato' => 'Número do ato', 'protocolo' => 'Protocolo',
        'registro' => 'Número do registro', 'data' => 'Data (opcional)', 'livro' => 'Livro (opcional)', 'tipo_pessoa' => 'Pessoa',
        'nome' => 'Nome', 'documento' => 'CPF ou CNPJ', 'conjuge1_nome' => 'Nome de um cônjuge', 'conjuge1_cpf' => 'CPF desse cônjuge',
        'conjuge2_nome' => 'Nome do outro cônjuge', 'conjuge2_cpf' => 'CPF do outro cônjuge', 'data_casamento' => 'Data do casamento',
        'condominio' => 'Nome do condomínio', 'produto' => 'Produto (ex.: Soja)', 'safra' => 'Safra (ex.: 2025/2026)',
        'quesitos' => 'Quesitos (as perguntas ao cartório)', 'anexos' => 'Documentos (PDF ou JPG)',
    ];

    /** Par `tipo/pedido_por` → campos obrigatórios e opcionais (os do robô, provados ao vivo em 01/12/2026). */
    private const PARES = [
        '6/4' => [['matricula'], [], true], '21/4' => [['matricula'], [], true], '2/4' => [['matricula'], []],
        '7/4' => [['matricula', 'ato'], []], '7/10' => [['protocolo'], []],
        '7/11' => [['registro', 'ato'], []], '8/11' => [['registro', 'ato'], []], '22/11' => [['registro', 'ato'], []],
        '9/11' => [['registro'], []], '10/11' => [['registro'], []],
        '6/5' => [['transcricao'], ['data', 'livro']], '2/5' => [['transcricao'], ['data', 'livro']], '4/5' => [['transcricao'], ['data', 'livro']],
        '1/6' => [['tipo_pessoa', 'nome', 'documento'], []], '9/6' => [['nome', 'documento'], [], false, true], '10/6' => [['nome', 'documento'], [], false, true],
        '5/7' => [['registro'], ['data_casamento']],
        '5/8' => [['conjuge1_nome', 'conjuge2_nome', 'data_casamento', 'conjuge1_cpf', 'conjuge2_cpf'], []],
        '8/12' => [['condominio'], []],
        '22/15' => [['documento', 'nome', 'produto', 'safra'], []],
        '13/4' => [['matricula', 'quesitos'], [], true], '13/5' => [['transcricao', 'quesitos'], ['data', 'livro']],
        '13/11' => [['registro', 'quesitos'], []],
        '14/6' => [['nome', 'documento'], [], false, true], '14/11' => [['registro'], []],
        '16/13' => [['anexos'], []],
    ];

    public static function produto(string $chave): ?array
    {
        return self::PRODUTOS[$chave] ?? null;
    }

    /** Vendável na tela: do catálogo e fora da trava por produto (`certidoes_tipo.fechadas`). */
    public static function aberta(string $chave): bool
    {
        return self::produto($chave) !== null
            && ! in_array($chave, (array) config('consultas.registradores.certidoes_tipo.fechadas', []), true);
    }

    /** @return array<string, string> pedido_por → rótulo, só os pares do catálogo */
    public static function pedidosDe(string $chave): array
    {
        $p = self::produto($chave);
        if ($p === null) {
            return [];
        }

        return collect($p['pedidos'])->filter(fn ($pp) => isset(self::PARES[$p['tipo'].'/'.$pp]))
            ->mapWithKeys(fn ($pp) => [$pp => self::PEDIDOS[$pp]])->all();
    }

    /** @return list<array{campo: string, rotulo: string, obrigatorio: bool}> */
    public static function campos(string $chave, string $pedidoPor): array
    {
        $par = self::par($chave, $pedidoPor);
        if ($par === null) {
            return [];
        }

        return [...array_map(fn ($c) => ['campo' => $c, 'rotulo' => self::ROTULOS[$c], 'obrigatorio' => true], $par[0]),
            ...array_map(fn ($c) => ['campo' => $c, 'rotulo' => self::ROTULOS[$c], 'obrigatorio' => false], $par[1])];
    }

    /** Campos normalizados, ou `null` quando o par não existe, sobra campo, falta obrigatório ou algum é inválido. */
    public static function validar(string $chave, string $pedidoPor, array $campos): ?array
    {
        $par = self::par($chave, $pedidoPor);
        if ($par === null) {
            return null;
        }
        [$obrigatorios, $opcionais] = $par;
        $aceitaCnm = $par[2] ?? false;
        $soCpf = $par[3] ?? false;
        $limpos = [];
        foreach ($campos as $k => $v) {
            if (! in_array($k, [...$obrigatorios, ...$opcionais], true)) {
                return null;
            }
            if ($k === 'anexos') {
                // `{caixa: token}`; o token vira arquivo e hash na cotação, com a conta ({@see AnexosOnr::resolver}).
                if (! is_array($v) || $v === [] || array_diff_key($v, AnexosOnr::CAIXAS) !== []
                    || array_filter($v, fn ($t) => ! is_string($t) || ! Str::isUuid($t)) !== []) {
                    return null;
                }
                $limpos[$k] = $v;

                continue;
            }
            if (is_array($v)) {
                return null;
            }
            if ($v === null || trim((string) $v) === '') {
                continue;
            }
            $limpo = self::normalizar((string) $k, (string) $v);
            if ($limpo === null) {
                return null;
            }
            $limpos[$k] = $limpo;
        }
        foreach ($obrigatorios as $k) {
            if (! isset($limpos[$k])) {
                return null;
            }
        }
        if (isset($limpos['matricula']) && strlen($limpos['matricula']) === 16 && ! $aceitaCnm) {
            return null;
        }
        if ($soCpf && strlen($limpos['documento'] ?? '') !== 11) {
            return null;
        }
        if (isset($limpos['tipo_pessoa']) && ($limpos['tipo_pessoa'] === 'PF') !== (strlen($limpos['documento'] ?? '') === 11)) {
            return null;
        }

        return self::ordenar($limpos, [...$obrigatorios, ...$opcionais]);
    }

    private static function par(string $chave, string $pedidoPor): ?array
    {
        $p = self::produto($chave);
        if ($p === null || ! in_array($pedidoPor, $p['pedidos'], true)) {
            return null;
        }

        return self::PARES[$p['tipo'].'/'.$pedidoPor] ?? null;
    }

    private static function ordenar(array $campos, array $ordem): array
    {
        return array_merge(array_intersect_key(array_flip($ordem), $campos), $campos);
    }

    private static function normalizar(string $campo, string $v): ?string
    {
        $nome = Str::upper(trim((string) preg_replace('/\s+/u', ' ', $v)));
        $numero = function (int $max) use ($v): ?string {
            if (preg_match('/^\s*\d[\d.\s-]*$/', $v) !== 1) {
                return null;
            }
            $d = (string) preg_replace('/\D/', '', $v);
            $sem = ltrim($d, '0');

            return $sem !== '' && strlen($d) <= $max ? $sem : null;
        };

        return match ($campo) {
            'matricula' => (function () use ($v) {
                if (preg_match('/^\s*\d[\d.\s-]*$/', $v) !== 1) {
                    return null;
                }
                $d = (string) preg_replace('/\D/', '', $v);
                $m = strlen($d) === 16 ? $d : ltrim($d, '0');

                return preg_match('/^(?:\d{1,7}|\d{16})$/', $m) === 1 && (int) $m > 0 ? $m : null;
            })(),
            'transcricao', 'registro' => $numero(9),
            'ato' => $numero(6),
            'protocolo' => $numero(12),
            'livro' => preg_match('/^[0-9A-Z-]{1,10}$/', $nome) === 1 ? $nome : null,
            'data', 'data_casamento' => self::data($v),
            'nome', 'conjuge1_nome', 'conjuge2_nome', 'condominio' => mb_strlen($nome) >= 3 && mb_strlen($nome) <= 150 ? $nome : null,
            'documento' => Documento::valido(Documento::normalizar($v)) ? Documento::normalizar($v) : null,
            'conjuge1_cpf', 'conjuge2_cpf' => strlen(Documento::normalizar($v)) === 11 && Documento::valido(Documento::normalizar($v)) ? Documento::normalizar($v) : null,
            'tipo_pessoa' => in_array($nome, ['PF', 'PJ'], true) ? $nome : null,
            'produto' => mb_strlen(trim($v)) >= 2 && mb_strlen(trim($v)) <= 60 && preg_match('/[<>"]/', $v) !== 1 ? trim($v) : null,
            'safra' => preg_match('/^(\d{4})\/(\d{4})$/', trim($v), $m) === 1 && (int) $m[2] === (int) $m[1] + 1 ? $m[0] : null,
            // Igual ao robô: perguntas no "Observações" da tela do cartório, 10 a 1500 caracteres, sem marcação.
            'quesitos' => (function () use ($v) {
                $t = trim((string) preg_replace('/\r\n?/', "\n", $v));

                return mb_strlen($t) >= 10 && mb_strlen($t) <= 1500 && preg_match('/[<>]/', $t) !== 1 ? $t : null;
            })(),
            default => null,
        };
    }

    private static function data(string $v): ?string
    {
        $t = trim($v);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m) === 1) {
            $t = "{$m[3]}/{$m[2]}/{$m[1]}";
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $t, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return $t;
    }
}
