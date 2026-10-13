<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSollosBase;
use App\Support\Consultas\ExigeDeposito;

/**
 * Cadastro no bureau de crédito Quod — Sollos #118 (CPF, R$ 0,59) / #119 (CNPJ, R$ 0,79).
 * Medidas na Fase A de 2026-10-07 (docs/provedores/sollos/credito-avulsas.md).
 *
 * Aqui o produto É o cadastro, e é a exceção à minimização das outras fontes de crédito: grava nome,
 * nascimento (ou abertura), situação do documento, endereços e telefones do PRÓPRIO titular, com a
 * data em que a base viu cada um pela última vez. E-mails, gênero, sócios e empresas ligadas ficam
 * de fora — não são o que o card promete.
 *
 * Veredito: registro achado = `Positiva` (o card não tem badge de regularidade, ver
 * `ResultadoDetalhePresenter::SEM_VEREDITO`); lista vazia = `Negativa`; `Header.Status` ≠ 0 ou
 * resposta sem `Records` = `INDETERMINADO`.
 */
class CadastroQuodFonte extends FonteSollosBase implements FonteSemComprovanteDaOrigem
{
    private const MAX_CONTATOS = 30;

    /** Situação do CPF no Quod — os códigos da Receita. Fora do mapa, o código cru. */
    private const SITUACAO_CPF = [
        'R' => 'Regular',
        'P' => 'Pendente de regularização',
        'S' => 'Suspensa',
        'C' => 'Cancelada',
        'N' => 'Nula',
        'T' => 'Titular falecido',
    ];

    public function chave(): string
    {
        return 'cadastro_quod';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo)
            && ! ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)
            ? ExigeDeposito::MOTIVO
            : parent::motivoIndisponivel($alvo);
    }

    protected function idConsulta(string $tipoPessoa): string
    {
        return $tipoPessoa === 'PF'
            ? (string) config('consultas.providers.sollos.consultas.cadastro_quod_pf', '118')
            : (string) config('consultas.providers.sollos.consultas.cadastro_quod_pj', '119');
    }

    /**
     * O MAIOR dos dois (#119, R$ 0,79; o #118 custa R$ 0,59): é o que o plano ao custo e o piso
     * leem, e vender o PJ abaixo do que a Sollos cobra seria prejuízo. O custo real de cada chamada
     * vai pelo preço por id (`consultas.providers.sollos.precos`) no ledger do provedor.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cadastro_quod', 0.79);
    }

    public function colunasComprovante(): array
    {
        return [
            'tipo' => 'Tipo',
            'contato' => 'Endereço / telefone',
            'visto_em' => 'Visto pela base em',
        ];
    }

    protected function origemBase(): string
    {
        return 'Informação de bureau de crédito (base privada, Quod). Não é certidão e não substitui a '
            .'consulta formal ao SPC/Serasa/Boa Vista.';
    }

    protected function mapearSucesso(array $r): array
    {
        $resposta = $r['resposta']['QuodReportResponseEx'] ?? $r['resposta']['ReportPJResponseEx'] ?? null;
        $response = is_array($resposta) ? ($resposta['Response'] ?? null) : null;
        $records = is_array($response) ? ($response['Records'] ?? null) : null;

        if (! is_array($records) || (int) ($response['Header']['Status'] ?? -1) !== 0) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem o cadastro do documento.'];
        }

        $lista = $records['Record'] ?? $records['ReportPJOutput'] ?? [];
        $registro = is_array($lista) ? ($lista[0] ?? null) : null;
        $info = is_array($registro) ? ($registro['BestInfo'] ?? null) : null;

        if (! is_array($info)) {
            return [
                'status' => 'Negativa',
                'nada_consta' => true,
                'registros' => [],
                'mensagem' => 'O bureau não tem cadastro para este documento.',
            ];
        }

        $pj = isset($info['CompanyName']);
        $registros = $this->contatos($info);

        return array_filter([
            'status' => 'Positiva',
            'nada_consta' => false,
            'nome' => $this->texto($pj ? $info['CompanyName'] : ($info['PersonName']['Name']['Full'] ?? null)),
            'nome_fantasia' => $pj ? $this->texto($info['TradeName'] ?? null) : null,
            'data_nascimento' => $pj ? null : $this->data($info['DOB'] ?? null),
            'data_abertura' => $pj ? $this->data($info['DateFoundation'] ?? null) : null,
            'situacao_origem' => $pj
                ? $this->titulo($info['CompanyStatus'] ?? null)
                : $this->situacaoCpf($info['CPFStatus'] ?? null),
            'total_registros' => count($registros),
            'registros' => $registros,
            'mensagem' => 'Cadastro encontrado no bureau: '.count($registros).' endereço(s) e telefone(s).',
        ], fn ($v) => $v !== null);
    }

    /** @return list<array{tipo: string, contato: string, visto_em?: string}> */
    private function contatos(array $info): array
    {
        $enderecos = array_merge(
            isset($info['Address']) && is_array($info['Address']) ? [$info['Address']] : [],
            $this->lista($info['AddressHistory']['Address'] ?? []),
        );
        $telefones = array_merge(
            [is_array($info['PhoneNumber'] ?? null) ? $info['PhoneNumber'] : ['PhoneNumber' => $info['PhoneNumber'] ?? null]],
            $this->lista($info['PhoneNumberHistory']['PhoneNumber'] ?? []),
        );

        $linhas = [];
        foreach ($enderecos as $e) {
            $this->acrescentar($linhas, 'Endereço', $this->endereco((array) $e), $e['DateLastSeen'] ?? null);
        }
        foreach ($telefones as $t) {
            $this->acrescentar($linhas, 'Telefone', $this->telefone($t['PhoneNumber'] ?? null), $t['DateLastSeen'] ?? null);
        }

        return array_values($linhas);
    }

    private function acrescentar(array &$linhas, string $tipo, ?string $contato, mixed $visto): void
    {
        if ($contato === null || isset($linhas[$tipo.$contato]) || count($linhas) >= self::MAX_CONTATOS) {
            return;
        }
        $linhas[$tipo.$contato] = array_filter(
            ['tipo' => $tipo, 'contato' => $contato, 'visto_em' => $this->data($visto)],
            fn ($v) => $v !== null,
        );
    }

    private function endereco(array $e): ?string
    {
        $rua = trim(implode(', ', array_filter([$this->texto($e['Street'] ?? null), $this->texto($e['Number'] ?? null)])));
        $cidade = implode('/', array_filter([$this->texto($e['City'] ?? null), $this->texto($e['State'] ?? null)]));
        $partes = array_filter([
            $rua ?: null,
            $this->texto($e['Complement'] ?? null),
            $this->texto($e['Neighborhood'] ?? null),
            $cidade ?: null,
            ($cep = $this->texto($e['PostalCode'] ?? null)) ? 'CEP '.$cep : null,
        ]);

        return $partes === [] ? null : implode(' - ', $partes);
    }

    private function telefone(mixed $numero): ?string
    {
        $d = preg_replace('/\D/', '', (string) ($numero ?? ''));

        return match (strlen($d)) {
            10 => '('.substr($d, 0, 2).') '.substr($d, 2, 4).'-'.substr($d, 6),
            11 => '('.substr($d, 0, 2).') '.substr($d, 2, 5).'-'.substr($d, 7),
            0 => null,
            default => $d,
        };
    }

    /** `{Year, Month, Day}` → "dd/mm/aaaa". */
    private function data(mixed $d): ?string
    {
        if (! is_array($d) || ! is_numeric($d['Year'] ?? null) || (int) $d['Year'] < 1800) {
            return null;
        }

        return sprintf('%02d/%02d/%04d', (int) ($d['Day'] ?? 0), (int) ($d['Month'] ?? 0), (int) $d['Year']);
    }

    private function situacaoCpf(mixed $codigo): ?string
    {
        $codigo = strtoupper((string) $this->texto($codigo));

        return $codigo === '' ? null : (self::SITUACAO_CPF[$codigo] ?? $codigo);
    }

    private function titulo(mixed $texto): ?string
    {
        $texto = $this->texto($texto);

        return $texto === null ? null : mb_convert_case(mb_strtolower($texto), MB_CASE_TITLE);
    }

    private function lista(mixed $valor): array
    {
        if (! is_array($valor)) {
            return [];
        }

        return array_is_list($valor) ? array_filter($valor, 'is_array') : [$valor];
    }
}
