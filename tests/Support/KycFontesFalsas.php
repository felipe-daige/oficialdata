<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\CndtFonte;
use App\Support\Kyc\ComposicaoKycEmpresa;

/** Fonte de mentira do KYC: a chave da composição, respondendo pela InfoSimples falsa. */
function fonteKyc(string $chave, bool $pronta = true): CndtFonte
{
    return new class($chave, $pronta) extends CndtFonte
    {
        public function __construct(private string $nome, private bool $no_ar) {}

        public function chave(): string
        {
            return $this->nome;
        }

        public function fornece(): array
        {
            return [$this->nome];
        }

        public function pronta(): bool
        {
            return $this->no_ar;
        }

        public function provider(): string
        {
            return 'infosimples';
        }

        public function aplicavelPara(array $alvo): bool
        {
            return true;
        }

        public function custoCreditos(): float
        {
            return 0.0;
        }

        public function aceitaPessoa(): array
        {
            return ['PJ'];
        }

        public function params(array $alvo): array
        {
            // `fonte` separa as chamadas no cache de dedup, que é por slug e parâmetros.
            return ['cnpj' => $alvo['cnpj'] ?? $alvo['documento'], 'fonte' => $this->nome];
        }

        public function normalizar(array $raw, string $status = 'sucesso'): array
        {
            $bloco = $this->nome === 'cadastro'
                ? ['razao_social' => 'ALVO LTDA', 'situacao_cadastral' => 'ATIVA']
                : [$this->nome => ['status' => 'Negativa', 'registros' => []]];

            return $bloco + ['consultas_realizadas' => [$this->nome]];
        }
    };
}

/** @param  list<string>  $foraDoAr */
function registrarFontesKyc(array $foraDoAr = []): void
{
    app()->instance(FonteRegistry::class, new FonteRegistry(array_map(
        fn (string $chave) => fonteKyc($chave, ! in_array($chave, $foraDoAr, true)),
        ComposicaoKycEmpresa::fontes(),
    )));
}
