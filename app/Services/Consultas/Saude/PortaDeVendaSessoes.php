<?php

namespace App\Services\Consultas\Saude;

use App\Services\Rpa\JuntasSessaoVigia;

/**
 * Fecha a porta de venda da fonte cuja SESSÃO caiu.
 *
 * 🔴 **O buraco que esta classe tapa, medido em 03/11/2026.** O `JuntasSessaoVigia` sabia que a
 * sessão tinha caído e avisava o admin; quem tira a fonte da prateleira é a {@see PortaDeVenda},
 * e ela era alimentada **só pelos canários HTTP** — o `rpa:juntas-vigiar` não a chamava nenhuma
 * vez. Naquele dia `certidao_tjsp_criminal_eproc` (sinal `eproc_tjsp` em CAIU),
 * `mte_certidao_debitos` (`mte` em SEM_CHROME) e `ccc_ie` estavam à venda **na tela e na API**
 * com a sessão morta, e a falha só apareceria depois da cobrança. Análise:
 * docs/plataforma/rpa/organizacao-da-frota.md §F5.
 *
 * 🔴 **O que conta como queda é a definição que o projeto já tinha**, `JuntasSessaoVigia::QUEDA`
 * = `CAIU` e `SEM_CHROME`. `INDEFINIDO` fica **de fora de propósito**: desconexão do Chrome não
 * comprova perda de sessão, e derrubar fonte boa por falta de informação nossa é o erro oposto,
 * igualmente caro. Quem quiser mudar isso muda a constante, num lugar só.
 *
 * A cadência casa com a máquina que já existe: o `rpa:juntas-vigiar` roda de 10 em 10 minutos e a
 * `PortaDeVenda` exige **duas falhas separadas por 10 min** antes de derrubar — então uma sessão
 * que pisca não tira nada da venda, e uma que morreu sai em 10 a 20 minutos. O primeiro `VIVO`
 * devolve a fonte sozinho.
 */
class PortaDeVendaSessoes
{
    public function __construct(
        private readonly JuntasSessaoVigia $vigia,
        private readonly PortaDeVenda $porta,
    ) {}

    /**
     * Avalia todas as fontes que dependem de sessão e devolve o que foi decidido, por fonte.
     *
     * @return array<string, array{estado: string, sinais: list<string>, culpado: ?string}>
     */
    public function avaliar(bool $avisar = true): array
    {
        $estados = $this->vigia->estados();
        $rotulos = JuntasSessaoVigia::catalogo();
        $decisoes = [];

        foreach ($this->vigia->mapaVenda() as $fonte => $sinais) {
            $sinais = array_values((array) $sinais);
            $culpado = null;
            $estado = 'VIVO';

            foreach ($sinais as $sinal) {
                $atual = $this->estadoDe($estados, $sinal);

                if (in_array($atual, JuntasSessaoVigia::QUEDA, true)) {
                    $estado = $atual;
                    $culpado = $sinal;
                    break;
                }

                if ($atual !== 'VIVO') {
                    // INDEFINIDO e afins: não há prova de vida, mas também não há prova de queda.
                    // Não derruba e não reabre — a fonte fica como está, e o painel segue
                    // mostrando "sem prova", que é a informação honesta.
                    $estado = 'SEM_PROVA';
                    $culpado = $sinal;
                }
            }

            $decisoes[$fonte] = ['estado' => $estado, 'sinais' => $sinais, 'culpado' => $culpado];

            if ($estado === 'SEM_PROVA') {
                continue;
            }

            $rotulo = $culpado !== null ? ($rotulos[$culpado] ?? $culpado) : 'sessão';

            $this->porta->registrar(
                alvo: 'sessao:'.$fonte,
                rotulo: 'sessão '.$rotulo,
                fontes: [$fonte],
                estado: $estado,
                // 🔴 `jaPassou` é SEMPRE verdadeiro aqui, ao contrário do canário HTTP, e o motivo
                // é que o universo é outro: `mapaVenda()` só lista fonte que está em
                // `advocacia.fontes_publicas_liberadas`, e liberar é ato deliberado do Felipe
                // depois de a fonte ter entregue. Não existe, neste caminho, o caso "alvo novo que
                // nunca passou" que aquela guarda protege — e usá-la aqui deixaria a porta inerte
                // justamente nas fontes que já estão mortas hoje, que é o problema que esta classe
                // nasceu para resolver.
                jaPassou: true,
            );
        }

        if ($avisar) {
            $this->porta->avisar();
        }

        return $decisoes;
    }

    /** @param  array<string, mixed>  $estados */
    private function estadoDe(array $estados, string $sinal): string
    {
        $bruto = $estados[$sinal] ?? null;

        if (is_array($bruto)) {
            $bruto = $bruto['estado'] ?? null;
        }

        return is_string($bruto) && $bruto !== '' ? $bruto : 'INDEFINIDO';
    }
}
