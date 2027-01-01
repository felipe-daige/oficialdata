<?php

namespace App\Services\Consultas\Dto;

use App\Support\DataBr;
use App\Support\Documento;
use App\Support\Uf;
use Illuminate\Support\Str;

final readonly class TjpaCertidaoConsultaV1
{
    public function __construct(
        public string $documento,
        public string $nome,
        public ?string $nomeMae,
        public ?string $nascimento,
        public ?string $estadoCivil,
        public ?string $nacionalidade,
        public ?string $ufNascimento,
    ) {}

    public static function doAlvo(array $alvo): self
    {
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
        $pf = strlen($documento) === 11;

        return new self(
            $documento,
            trim((string) ($pf ? ($alvo['nome'] ?? '') : ($alvo['razao_social'] ?? ''))),
            $pf ? trim((string) ($alvo['nome_mae'] ?? '')) : null,
            $pf ? trim((string) ($alvo['birthdate'] ?? $alvo['data_nascimento'] ?? '')) : null,
            $pf ? trim((string) ($alvo['estado_civil'] ?? '')) : null,
            $pf ? trim((string) ($alvo['nacionalidade'] ?? '')) : null,
            $pf ? Uf::normalizar((string) ($alvo['uf_nascimento'] ?? '')) : null,
        );
    }

    public function pf(): bool
    {
        return strlen($this->documento) === 11;
    }

    public function nascimentoBr(): ?string
    {
        $data = DataBr::formatar($this->nascimento);

        if ($data === null || ! preg_match('~^(\d{2})/(\d{2})/(\d{4})$~D', $data, $partes)) {
            return null;
        }

        return checkdate((int) $partes[2], (int) $partes[1], (int) $partes[3]) ? $data : null;
    }

    public function completa(): bool
    {
        // A máscara do portal aceita CPF e CNPJ numéricos.
        return ctype_digit($this->documento)
            && Documento::valido($this->documento)
            && $this->nome !== ''
            && (! $this->pf() || (filled($this->nomeMae) && $this->nascimentoBr() !== null
                && $this->estadoCivilNoPortal() !== null
                && self::brasileira($this->nacionalidade) && Uf::valida($this->ufNascimento)));
    }

    public static function brasileira(?string $nacionalidade): bool
    {
        return in_array(mb_strtolower(trim((string) $nacionalidade)), ['brasileira', 'brasileiro'], true);
    }

    /** Rótulos medidos no formulário PF (docs/provedores/tjpa/smokes.md). */
    public function estadoCivilNoPortal(): ?string
    {
        return match (strtoupper(Str::ascii((string) $this->estadoCivil, 'pt'))) {
            'SOLTEIRO', 'SOLTEIRA' => 'SOLTEIRO',
            'CASADO', 'CASADA' => 'CASADO',
            'SEPARADO', 'SEPARADA', 'SEPARADO JUDICIALMENTE', 'SEPARADA JUDICIALMENTE' => 'SEPARADO',
            'DIVORCIADO', 'DIVORCIADA' => 'DIVORCIADO',
            'VIUVO', 'VIUVA' => 'VIÚVO',
            'UNIAO ESTAVEL' => 'UNIÃO ESTÁVEL',
            default => null,
        };
    }
}
