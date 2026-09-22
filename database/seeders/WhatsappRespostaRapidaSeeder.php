<?php

namespace Database\Seeders;

use App\Models\WhatsappRespostaRapida;
use Illuminate\Database\Seeder;

/**
 * Semeia respostas rápidas GLOBAIS (`user_id = null`, visíveis a todo agente) do inbox de
 * WhatsApp — ponto de partida pro atendimento manual, editável/removível depois pelo admin.
 *
 * `{nome}` é trocado pelo primeiro nome de QUEM ESTÁ ATENDENDO na hora de montar o dropdown
 * ({@see \App\Http\Controllers\Dashboard\WhatsappController::respostasRapidasDoAgente}) — o texto
 * é global, a assinatura é de cada um. Escrito sem artigo ("aqui é {nome}", não "aqui é o {nome}")
 * porque o agente pode ser de qualquer gênero e a resposta é a mesma para todos.
 *
 * Idempotente por `atalho`: `firstOrCreate` não duplica em novo deploy nem sobrescreve edição.
 */
class WhatsappRespostaRapidaSeeder extends Seeder
{
    public function run(): void
    {
        $padrao = [
            [
                'atalho' => 'Saudação',
                'corpo' => 'Oi, tudo bem? Aqui é {nome}, da equipe OficialData. Como posso ajudar?',
                'ordem' => 1,
            ],
            [
                'atalho' => 'Só um instante',
                'corpo' => 'Deixa eu confirmar isso aqui e já te respondo.',
                'ordem' => 2,
            ],
            [
                'atalho' => 'Fora do horário',
                'corpo' => 'Recebi sua mensagem. Nosso atendimento é de segunda a sexta, das 9h às 18h — te respondo assim que abrirmos.',
                'ordem' => 3,
            ],
            [
                'atalho' => 'Pedindo CNPJ/CPF',
                'corpo' => 'Pra localizar seu cadastro, me passa o CNPJ ou CPF, por favor?',
                'ordem' => 4,
            ],
            [
                'atalho' => 'Encerramento',
                'corpo' => 'Fico à disposição. Qualquer coisa, é só chamar por aqui.',
                'ordem' => 5,
            ],
        ];

        foreach ($padrao as $item) {
            WhatsappRespostaRapida::firstOrCreate(
                ['user_id' => null, 'atalho' => $item['atalho']],
                ['corpo' => $item['corpo'], 'ordem' => $item['ordem']]
            );
        }
    }
}
