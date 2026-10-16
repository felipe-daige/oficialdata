<?php

namespace App\Services\Consultas\Fontes\Investigacao;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteComprovanteLocalizavel;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSkynetBase;
use App\Support\Cpf;
use App\Support\Parentesco;
use App\Support\TelefoneBr;

/**
 * Ficha investigativa de uma pessoa física a partir do CPF (`/cpf3`).
 *
 * Devolve o que as fontes oficiais não abrem: endereços conhecidos, telefones com operadora,
 * parentes, filiação e e-mails. No canvas de investigação é o que transforma um sócio identificado
 * numa rede de contato e localização.
 *
 * 🔴 **Descoberta, não prova.** Nada aqui tem fé pública: é agregação de bases de terceiro, pode
 * estar desatualizada e não vira documento anexável. Serve para achar o fio — quem prova é a
 * certidão, que é outro produto.
 *
 * 🔴 **Vizinhos são descartados.** A origem devolve nome e CPF de vizinhos, que é dado pessoal de
 * gente sem ligação nenhuma com o caso. Não entra na estrutura nem no banco.
 *
 * 🔴 **`FonteNaoIdempotente`, pela mesma razão do pedido de cartório.** A origem é um bot de
 * terceiro atrás de uma conta de USUÁRIO no Telegram, e a mensagem é at-most-once: um silêncio pode
 * ter consumido a consulta do plano de lá e perdido só a resposta. Sem este contrato, o `retry`
 * entrava no auto-retry in-job e na fila de pendências, e a plataforma reenviava `/cpf3` sozinha —
 * duplicando mensagem, que é o padrão de spam que custa a CONTA, não a mensagem.
 */
class InvestigativaCpfFonte extends FonteSkynetBase implements FonteComprovanteFicha, FonteComprovanteLocalizavel, FonteNaoIdempotente, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'investigativa_cpf';
    }

    /** 🔴 `/cpf3`, não `/cpf`. */
    public function slug(): string
    {
        return '/cpf3';
    }

    protected function comando(): string
    {
        return 'cpf';
    }

    public function motivoSemReteste(): string
    {
        return 'A origem desta busca responde por mensagem, e uma tentativa sem resposta pode ter '
            .'sido entregue mesmo assim — repetir sozinho mandaria a mesma pergunta duas vezes. '
            .'O valor foi devolvido integralmente ao seu saldo; refazer a busca é um clique seu.';
    }

    protected function mapearSucesso(array $e): array
    {
        return [
            'status' => 'Positiva',
            'nome' => $e['nome'] ?? null,
            'nascimento' => $e['nascimento'] ?? null,
            'idade' => $e['idade'] ?? null,
            'sexo' => $e['sexo'] ?? null,
            'mae' => $e['mae'] ?? null,
            'pai' => $e['pai'] ?? null,
            'estado_civil' => $e['estado_civil'] ?? null,
            'nacionalidade' => $e['nacionalidade'] ?? null,
            'escolaridade' => $e['escolaridade'] ?? null,
            'profissao' => $e['profissao'] ?? null,
            'titulo_eleitoral' => $e['titulo_eleitoral'] ?? null,
            'pis' => $e['pis'] ?? null,
            'status_receita' => $e['status_receita'] ?? null,
            'enderecos' => $e['enderecos'] ?? [],
            'telefones' => $e['telefones'] ?? [],
            'emails' => $e['emails'] ?? [],
            'parentes' => $e['parentes'] ?? [],
            'societario' => $e['societario'] ?? [],
            'total_enderecos' => count($e['enderecos'] ?? []),
            'total_telefones' => count($e['telefones'] ?? []),
            'total_parentes' => count($e['parentes'] ?? []),
        ];
    }

    /** O dossiê não é uma relação de linhas iguais: o corpo do comprovante são as fichas abaixo. */
    public function colunasComprovante(): array
    {
        return [];
    }

    /**
     * 🔴 **É o comprovante mais importante do catálogo, e a razão é o uso, não o preço.**
     *
     * O que o cliente compra aqui é LARGURA: o mapa de onde procurar em seguida. Semanas depois,
     * quando ele reabre o caso, o texto do chat já não existe em lugar nenhum — o PDF é tudo o que
     * sobrou. Se a peça não trouxer os contatos e as sociedades por extenso, ele recompra a mesma
     * ficha para reler o que já tinha pago. Documento incompleto aqui não é falta de acabamento: é
     * o cliente pagando duas vezes pela mesma resposta.
     *
     * Por isso nada é resumido em "3 telefones": as três listas saem item a item.
     *
     * ⚠️ `idade` fica FORA de propósito, como no card. É número derivado que apodrece — num
     * documento arquivado, que por definição é lido depois, ele afirmaria uma idade errada ao lado
     * da data de nascimento que a desmente.
     */
    public function fichasComprovante(array $bloco): array
    {
        $telefones = array_map(
            fn (array $t) => trim(implode(' · ', array_filter([
                TelefoneBr::formatar($t['numero'] ?? null),
                $t['operadora'] ?? null,
                match ($t['tipo'] ?? null) {
                    'proprietario' => 'titular',
                    'comercial' => 'comercial',
                    'referencial' => 'referência',
                    default => null,
                },
            ]))),
            (array) ($bloco['telefones'] ?? []),
        );

        $parentes = array_map(function (array $p): string {
            $cpf = preg_replace('/\D/', '', (string) ($p['cpf'] ?? '')) ?? '';

            return trim(implode(' · ', array_filter([
                $p['nome'] ?? null,
                // A origem escreve `MAE`/`IRMA(O)`; a linha é lida por gente.
                Parentesco::rotulo($p['parentesco'] ?? null),
                Cpf::valido($cpf) ? Cpf::formatar($cpf) : null,
            ])));
        }, (array) ($bloco['parentes'] ?? []));

        $societario = array_map(
            fn (array $s) => trim(implode(' · ', array_filter([$s['cnpj'] ?? null, $s['cargo'] ?? null]))),
            (array) ($bloco['societario'] ?? []),
        );

        return [
            [
                'titulo' => 'Identificação',
                'itens' => [
                    ['rotulo' => 'Nome', 'valor' => (string) ($bloco['nome'] ?? '')],
                    ['rotulo' => 'Nascimento', 'valor' => (string) ($bloco['nascimento'] ?? '')],
                    ['rotulo' => 'Sexo', 'valor' => (string) ($bloco['sexo'] ?? '')],
                    ['rotulo' => 'Mãe', 'valor' => (string) ($bloco['mae'] ?? '')],
                    ['rotulo' => 'Pai', 'valor' => (string) ($bloco['pai'] ?? '')],
                    ['rotulo' => 'Estado civil', 'valor' => (string) ($bloco['estado_civil'] ?? '')],
                    ['rotulo' => 'Profissão', 'valor' => (string) ($bloco['profissao'] ?? '')],
                    ['rotulo' => 'Nacionalidade', 'valor' => (string) ($bloco['nacionalidade'] ?? '')],
                    ['rotulo' => 'Escolaridade', 'valor' => (string) ($bloco['escolaridade'] ?? '')],
                    // Os dois que fazem trabalho depois: o primeiro adianta se vale comprar a
                    // `cadastro_pf`, o segundo é o parâmetro que a Quitação Eleitoral pede.
                    ['rotulo' => 'Situação na Receita', 'valor' => (string) ($bloco['status_receita'] ?? '')],
                    ['rotulo' => 'Título eleitoral', 'valor' => (string) ($bloco['titulo_eleitoral'] ?? ''), 'mono' => true],
                    ['rotulo' => 'PIS', 'valor' => (string) ($bloco['pis'] ?? ''), 'mono' => true],
                ],
            ],
            [
                'titulo' => 'Contatos e endereços conhecidos',
                'meta' => 'base agregada privada — conferir antes de usar',
                'listas' => [
                    ['titulo' => 'Endereços', 'linhas' => array_values(array_filter((array) ($bloco['enderecos'] ?? [])))],
                    ['titulo' => 'Telefones', 'linhas' => array_values(array_filter($telefones))],
                    ['titulo' => 'E-mails', 'linhas' => array_values(array_filter((array) ($bloco['emails'] ?? [])))],
                ],
            ],
            [
                'titulo' => 'Relações',
                // 🔴 O aviso é sobre TERCEIRO, e é o que separa investigar de expor: parente não é
                // parte. Ele entra na peça porque é caminho de investigação patrimonial, e o
                // documento tem de dizer isso a quem o receber.
                'meta' => 'terceiros não consultados — indício de rede, não de responsabilidade',
                'listas' => [
                    ['titulo' => 'Possíveis parentes', 'linhas' => array_values(array_filter($parentes))],
                    ['titulo' => 'Participação societária', 'linhas' => array_values(array_filter($societario))],
                ],
            ],
        ];
    }

    /**
     * Os endereços conhecidos, na ordem que a origem devolveu.
     *
     * ⚠️ A origem não diz qual é o atual e **não** ordena por data — a primeira linha é a primeira,
     * e nada além. Quem corta é o job (teto de 2): um dossiê com nove endereços viraria dezoito
     * imagens pagas e um PDF que ninguém lê. Aqui devolvemos tudo e deixamos o corte com quem
     * conhece o teto.
     */
    public function enderecosComprovante(array $bloco): array
    {
        return array_values(array_filter(
            (array) ($bloco['enderecos'] ?? []),
            fn ($linha) => is_string($linha) && trim($linha) !== '',
        ));
    }
}
