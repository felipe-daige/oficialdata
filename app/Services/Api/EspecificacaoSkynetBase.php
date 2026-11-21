<?php

namespace App\Services\Api;

/**
 * Base das APIs que saem pela ponte de Telegram (MTProto) — as consultas investigativas.
 *
 * 🔴 **A origem é um bot de terceiro atrás de uma conta de USUÁRIO no Telegram.** Não há API, não
 * há envelope e não há contrato do outro lado: a pergunta é uma mensagem e a resposta é texto que
 * nós estruturamos. Tudo o que esta camada promete é promessa NOSSA.
 *
 * 🔴 **Nenhuma delas é idempotente.** A mensagem é at-most-once: um silêncio pode ter consumido a
 * consulta do plano do outro lado e perdido só a resposta. Retry automático manda a mesma pergunta
 * duas vezes — é o padrão de spam que custa a CONTA, não a mensagem.
 *
 * 🔴 **Todas são fonte sensível.** Devolvem dado pessoal de terceiro que não pediu nada a ninguém.
 * Desde 2026-08-28 o escopo delas É emissível, e de lá até 2026-11-09 o controle foi `finalidade`
 * obrigatória a cada chamada, gravada na trilha com o token. O campo saiu da API por decisão do
 * Felipe: o que decide quem chama passou a ser SÓ a liberação por conta
 * ({@see \App\Support\FonteSensivel::liberadaPara}), e o propósito de cada consulta deixou de ser
 * declarado. Para estas cinco é a diferença mais sensível da mudança — registrada aqui de
 * propósito, porque é delas que a pergunta vai voltar.
 *
 * Desenho da ponte: `docs/plataforma/telegram.md`.
 */
abstract class EspecificacaoSkynetBase extends EspecificacaoApiBase
{
    protected function jurisdicao(): array
    {
        return ['BR'];
    }

    protected function nomeOrgao(): string
    {
        return 'Base agregada de terceiro (ponte Telegram)';
    }

    /**
     * As três cláusulas que valem para TODA fonte da ponte, na ordem em que importam.
     *
     * @return list<array{titulo: string, nivel: string, paragrafos: list<string>}>
     */
    protected function notasDaPonte(): array
    {
        return [
            $this->notaSensivel(),
            [
                'titulo' => 'Descoberta, não prova',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Nada que sai daqui tem fé pública. É agregação de bases de terceiro: pode estar '
                        .'desatualizada, pode estar errada, e não vira documento anexável.',
                    'Serve para achar o fio — o endereço para citar, o telefone para intimar, a empresa para '
                        .'investigar. Quem PROVA é a certidão, que é outro produto e cobra de novo.',
                ],
            ],
            [
                'titulo' => 'Não idempotente: nunca retente sozinho',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A origem recebe a pergunta como MENSAGEM, e mensagem é at-most-once. Silêncio não '
                        .'significa que a pergunta não chegou — significa só que a resposta não voltou.',
                    'Em caso de timeout, confira o histórico antes de reenviar: cada POST inicia uma nova '
                        .'consulta.',
                ],
            ],
        ];
    }
}
