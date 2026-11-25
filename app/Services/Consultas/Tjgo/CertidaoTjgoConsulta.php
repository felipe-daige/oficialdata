<?php

namespace App\Services\Consultas\Tjgo;

use App\Support\Documento;

/** Entrada declaratória; emissor Goiânia/12 medido com PDF de TODAS AS COMARCAS, sem inferir domicílio. */
final readonly class CertidaoTjgoConsulta
{
    public function __construct(
        public string $pessoa,
        public int $grau,
        public string $tipo,
        public array $alvo,
    ) {
        if (! in_array($pessoa, ['PF', 'PJ'], true) || ! in_array($grau, [1, 2], true)
            || ! in_array($tipo, ['civel', 'criminal'], true) || ($pessoa === 'PJ' && $grau === 1)) {
            throw new \InvalidArgumentException('Modalidade automática TJGO inexistente: PJ 1º grau exige distribuidor/custas.');
        }
    }

    public function documento(): string
    {
        return Documento::normalizar((string) ($this->alvo['documento'] ?? $this->alvo['cpf'] ?? $this->alvo['cnpj'] ?? '')) ?? '';
    }

    public function nome(): string
    {
        return trim((string) ($this->alvo['nome'] ?? '')) ?: trim((string) ($this->alvo['razao_social'] ?? ''));
    }

    /**
     * Nascimento no formato do TJGO, dd/mm/aaaa. A API publica `birthdate` em ISO (AAAA-MM-DD), e
     * sem esta conversão as 4 certidões PF recusavam todo pedido da API (prova de 22/11/2026). Data
     * ISO impossível (`1980-02-31`) segue como veio e cai na validação de `faltantes()`.
     */
    public function nascimento(): string
    {
        $bruto = trim((string) ($this->alvo['data_nascimento'] ?? $this->alvo['birthdate'] ?? ''));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $bruto)) {
            $data = \DateTimeImmutable::createFromFormat('!Y-m-d', $bruto);

            return $data && $data->format('Y-m-d') === $bruto ? $data->format('d/m/Y') : $bruto;
        }

        return $bruto;
    }

    public function faltantes(): array
    {
        $documento = $this->documento();
        $erros = [];
        if (! ctype_digit($documento) || strlen($documento) !== ($this->pessoa === 'PF' ? 11 : 14) || ! Documento::valido($documento)) {
            $erros[] = $this->pessoa === 'PF' ? 'CPF válido' : 'CNPJ numérico válido';
        }
        if (mb_strlen($this->nome()) < 3 || mb_strlen($this->nome()) > 255) {
            $erros[] = $this->pessoa === 'PF' ? 'nome completo' : 'razão social';
        }
        if ($this->pessoa === 'PF') {
            $mae = trim((string) ($this->alvo['nome_mae'] ?? ''));
            if (mb_strlen($mae) < 3 || mb_strlen($mae) > 255) {
                $erros[] = 'nome da mãe';
            }
            $nascimento = $this->nascimento();
            $data = \DateTimeImmutable::createFromFormat('!d/m/Y', $nascimento);
            if (! $data || $data->format('d/m/Y') !== $nascimento || $data > new \DateTimeImmutable('today')) {
                $erros[] = 'nascimento real em dd/mm/aaaa';
            }
        }

        return $erros;
    }

    public function endpoint(): string
    {
        return $this->grau === 1 ? 'CertidaoNegativaPositivaPublica'
            : ($this->pessoa === 'PF' ? 'CertidaoSegundoGrauNegativaPositivaPublica' : 'CertidaoSegundoGrauNegativaPositivaPublicaPJ');
    }

    public function campos(): array
    {
        $campos = ['PaginaAtual' => '3', 'PaginaAnterior' => 'null', 'TituloPagina' => 'null',
            'TipoArea' => $this->tipo === 'civel' ? '1' : '2', 'imgSubmeter' => 'Gerar Certidão'];
        $campos += $this->pessoa === 'PF'
            ? ['Nome' => $this->nome(), 'Cpf' => $this->documento(),
                'NomeMae' => trim((string) ($this->alvo['nome_mae'] ?? '')), 'DataNascimento' => $this->nascimento()]
            : ['RazaoSocial' => $this->nome(), 'Cnpj' => $this->documento()];
        if ($this->grau === 1) {
            $campos += ['Id_Comarca' => '12', 'Comarca' => 'GOIÂNIA'];
        }

        return $campos;
    }
}
