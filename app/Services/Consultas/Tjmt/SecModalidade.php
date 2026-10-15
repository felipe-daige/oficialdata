<?php

namespace App\Services\Consultas\Tjmt;

/** Uma certidão online do SEC/TJMT: tipo (cível, criminal, eleitoral) × grau (1, 2). */
final class SecModalidade
{
    public const TIPOS = ['civel', 'criminal', 'eleitoral'];

    public function __construct(public readonly string $tipo, public readonly int $grau)
    {
        if (! in_array($tipo, self::TIPOS, true) || ! in_array($grau, [1, 2], true)) {
            throw new \InvalidArgumentException("Modalidade SEC inválida: {$tipo}/{$grau}");
        }
    }

    /** @return list<self> */
    public static function todas(): array
    {
        $todas = [];
        foreach ([1, 2] as $grau) {
            foreach (self::TIPOS as $tipo) {
                $todas[] = new self($tipo, $grau);
            }
        }

        return $todas;
    }

    public static function deSlug(string $slug): ?self
    {
        return preg_match('#^tjmt-sec/([12])/(civel|criminal|eleitoral)$#', $slug, $m) ? new self($m[2], (int) $m[1]) : null;
    }

    /** As duas de 1º grau cível/criminal já existiam no catálogo com a chave curta. */
    public function chave(): string
    {
        return $this->grau === 1 && $this->tipo !== 'eleitoral'
            ? "certidao_tjmt_{$this->tipo}"
            : "certidao_tjmt_{$this->tipo}_{$this->grau}g";
    }

    public function slug(): string
    {
        return "tjmt-sec/{$this->grau}/{$this->tipo}";
    }

    /** Página do SEC de onde a tela pede o reCAPTCHA (o token é amarrado ao `websiteURL`). */
    public function pagina(): string
    {
        return match ([$this->grau, $this->tipo]) {
            [1, 'eleitoral'] => '/primeiro-grau/certidao-para-fins-eleitorais',
            [2, 'eleitoral'] => '/segundo-grau/eleitoral/certidao-negativa',
            [2, 'civel'], [2, 'criminal'] => '/segundo-grau/pessoa-fisica/certidao-negativa',
            default => '/primeiro-grau/certidao-negativa-pessoa-fisica',
        };
    }
}
