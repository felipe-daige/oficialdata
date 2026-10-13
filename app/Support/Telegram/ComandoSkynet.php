<?php

namespace App\Support\Telegram;

use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;

/**
 * Catálogo dos comandos do bot de terceiro, com a grafia EXATA e o formato exato de cada argumento.
 *
 * 🔴 Este é o único lugar onde a grafia de um comando aparece. É o mesmo princípio do catálogo da
 * InfoSimples: descobrir o formato certo na marra custa chamada, e chamada aqui é consulta contada
 * no plano de quem paga. `/cpf3` não é `/cpf` — decorar isso em quatro lugares é ter três lugares
 * errados.
 *
 * O argumento é NORMALIZADO antes de sair: o bot espera telefone como DDD+número tudo junto, sem
 * espaço nem traço, e mandar `(11) 99999-9999` gasta uma consulta para receber "não encontrado".
 */
enum ComandoSkynet: string
{
    case Cpf = 'cpf';
    case Cnpj = 'cnpj';
    case Email = 'email';
    case Placa = 'placa';
    case Nome = 'nome';
    case Telefone = 'telefone';

    /** A grafia exata que vai para o chat. */
    public function comando(): string
    {
        return match ($this) {
            // Não é `/cpf`. O bot atende `/cpf3`.
            self::Cpf => '/cpf3',
            self::Cnpj => '/cnpj',
            self::Email => '/email',
            self::Placa => '/placa',
            self::Nome => '/nome',
            self::Telefone => '/telefone',
        };
    }

    public function rotulo(): string
    {
        return match ($this) {
            self::Cpf => 'CPF',
            self::Cnpj => 'CNPJ',
            self::Email => 'E-mail',
            self::Placa => 'Placa de veículo',
            self::Nome => 'Nome completo',
            self::Telefone => 'Telefone',
        };
    }

    /**
     * Busca dado de PESSOA a partir de dado pessoal.
     *
     * Só o CNPJ fica de fora: pessoa jurídica não é titular de dado pessoal. Todo o resto parte de
     * um identificador de gente e devolve mais dados de gente — que é exatamente a operação que o
     * safeguard de finalidade existe para registrar.
     */
    public function pessoal(): bool
    {
        return $this !== self::Cnpj;
    }

    /** Ligado individualmente. CNPJ nasce desligado: existe para plugar depois, não para usar. */
    public function ativo(): bool
    {
        return (bool) config("telegram.skynet.comandos.{$this->value}", false);
    }

    /**
     * Deixa o argumento na forma que o bot espera, ou devolve `null` quando não dá.
     *
     * Recusar aqui é de graça; recusar depois custa uma consulta do plano.
     */
    public function normalizar(string $bruto): ?string
    {
        $bruto = trim($bruto);

        return match ($this) {
            self::Cpf => Cpf::valido($bruto) ? Cpf::digitos($bruto) : null,
            self::Cnpj => $this->soDigitos($bruto, 14),
            self::Email => filter_var($bruto, FILTER_VALIDATE_EMAIL) ? mb_strtolower($bruto) : null,
            self::Placa => $this->placa($bruto),
            self::Nome => $this->nome($bruto),
            self::Telefone => $this->telefone($bruto),
        };
    }

    public function exigencia(): string
    {
        return match ($this) {
            self::Cpf => 'CPF válido (11 dígitos).',
            self::Cnpj => 'CNPJ com 14 dígitos.',
            self::Email => 'E-mail válido.',
            self::Placa => 'Placa no padrão antigo (ABC1234) ou Mercosul (ABC1D23).',
            self::Nome => 'Nome completo: pelo menos duas palavras.',
            self::Telefone => 'DDD + número (10 ou 11 dígitos). O +55 do país pode vir junto.',
        };
    }

    private function soDigitos(string $bruto, int $tamanho): ?string
    {
        $digitos = Documento::normalizar($bruto) ?? '';

        return strlen($digitos) === $tamanho && Cnpj::valido($digitos) ? $digitos : null;
    }

    /** Padrão antigo `AAA9999` e Mercosul `AAA9A99`, sempre em caixa alta e sem hífen. */
    private function placa(string $bruto): ?string
    {
        $placa = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bruto) ?? '');

        return preg_match('/^[A-Z]{3}[0-9][0-9A-Z][0-9]{2}$/', $placa) === 1 ? $placa : null;
    }

    /**
     * Nome exige duas palavras: com uma só, a busca devolve o país inteiro e queima a consulta —
     * o comando é de nome COMPLETO.
     */
    private function nome(string $bruto): ?string
    {
        $nome = preg_replace('/\s+/', ' ', trim($bruto)) ?? '';

        return substr_count($nome, ' ') >= 1 && mb_strlen($nome) >= 5 ? $nome : null;
    }

    /** 🔴 DDD + número TUDO JUNTO, sem espaço, traço ou parêntese: é o formato que o bot aceita. */
    private function telefone(string $bruto): ?string
    {
        // 🔴 Ponto e barra são pontuação de DOCUMENTO, nunca de telefone. `669.996.722-08` tem os
        // mesmos 11 dígitos de `(66) 99967-2208`: sem esta guarda o `/telefone` saía com o CPF de
        // alguém, gastando consulta do plano para abrir uma diligência de linha telefônica contra
        // quem tinha acabado de colar um documento. Ninguém escreve telefone com ponto, e nem CPF
        // nem CNPJ se escrevem sem. O espelho no cliente é `detectarSemente()` em
        // `public/js/investigacao.js` — mudou aqui, mude lá.
        if (preg_match('#[./]#', $bruto) === 1) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $bruto) ?? '';

        // Número colado com o 55 do país: o bot quer DDD + número, então o prefixo sai. São 13 com
        // celular e **12 com fixo** — só o 13 era tratado, e `+55 67 3333-4444` era recusado como
        // "10 ou 11 dígitos" tendo exatamente isso depois do prefixo. `TelefoneBr::canonico` já
        // trata os dois; aqui era o único lugar que discordava.
        if (in_array(strlen($digitos), [12, 13], true) && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        }

        return in_array(strlen($digitos), [10, 11], true) ? $digitos : null;
    }
}
