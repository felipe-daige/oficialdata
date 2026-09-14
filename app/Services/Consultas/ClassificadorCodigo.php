<?php

namespace App\Services\Consultas;

class ClassificadorCodigo
{
    /** @return 'sucesso'|'nao_encontrado'|'indeterminado'|'erro_participante'|'retry'|'fatal' */
    public function classificar(int $codigo): string
    {
        foreach (config('consultas.codigos') as $status => $codigos) {
            if (in_array($codigo, $codigos, true)) {
                return $status;
            }
        }

        return 'fatal';
    }

    /**
     * O mesmo veredito, agora com o CORPO em mãos — e existe por UM caso: o `612` que mente.
     *
     * 🔴 **O `612` é "a origem não devolveu dados", e isso tem dois significados opostos.** No
     * normal ele é a resposta BOA: não há valor a receber, não há empresa do sócio, não há imóvel
     * do responsável — a ausência É o dado, e 20 fontes em produção dependem disso (CEIS, CNEP,
     * PGFN devedores, BCB, INPI, JUCESP, SPU, SIGEF...). Mas a origem também devolve `612` quando
     * a MÁQUINA dela falhou no meio do caminho, e aí nada foi descoberto sobre o alvo.
     *
     * Medido em 2026-09-11 no reteste da CEAT (`/tmp/ceat-smoke/`, 19 TRTs):
     *
     * | TRT | code | `errors[]` |
     * |---|---|---|
     * | 18 (GO) | **612** BILLABLE | "Atenção!Erro ao pesquisar CPF/CNPJ na Receita Federal." |
     * | 3 (MG) | **615** (retry) | "Falha no serviço de consulta de nomes por CPF/CNPJ" |
     *
     * 🔴 **É a MESMA falha com dois códigos diferentes** — a origem é que é inconsistente. O `615`
     * já cai em `retry` e faz a coisa certa; o `612` virava `nao_encontrado`, o badge escrevia
     * **"Não encontrada"** numa certidão de ações trabalhistas (que se lê como *"não há ações"*, o
     * oposto de um erro) e, por não ser falha estornável, o cliente pagava R$ 1,00 pelo rótulo.
     * Mesma família do falso "nada consta" do zero à esquerda: falha técnica lida como resposta
     * limpa. Pendência #22.
     *
     * ⚠️ **A discriminação é pelo CONTEÚDO do `errors[]`, nunca pela presença dele.** Todo `612`
     * legítimo também traz `errors[]` — é lá que a origem escreve "Não foram encontrados valores a
     * receber", "Não encontrou nenhuma empresa correspondente", "Não existe imóvel cadastrado para
     * este responsável". Uma regra "tem `errors[]` → INDETERMINADO" reprovaria as 20 fontes de uma
     * vez, que é o erro simétrico e igualmente caro.
     *
     * 🔴 **E a lista é ALLOWLIST de falha, não denylist de "nada consta"** — a direção importa. Uma
     * assinatura técnica que ainda não conhecemos mantém o comportamento de hoje (conhecido, e
     * errado só neste caso); uma frase de "nada consta" que ainda não conhecemos NUNCA vira falha.
     * O erro que este método pode cometer é o barato.
     *
     * Devolve `retry` — não `indeterminado` —, e é o que o `615` gêmeo já fazia: nada se descobriu
     * sobre o alvo, o auto-retry in-job tem chance real de entregar (a falha é transitória) e, se
     * não entregar, `ResultadoFonte::ehFalhaEstornavel()` devolve o dinheiro. `indeterminado` é
     * outra coisa: é o `611`, em que a origem responde DEFINITIVAMENTE sobre aquele alvo ("não
     * tenho como emitir para este contribuinte"). Aqui a origem não chegou a olhar o alvo.
     *
     * @param  array<string,mixed>  $corpo  resposta CRUA do provedor
     * @return 'sucesso'|'nao_encontrado'|'indeterminado'|'erro_participante'|'retry'|'fatal'
     */
    public function classificarResposta(int $codigo, array $corpo): string
    {
        $status = $this->classificar($codigo);

        if ($status === 'nao_encontrado' && $this->falhaTecnicaDisfarcada($corpo)) {
            return 'retry';
        }

        return $status;
    }

    /**
     * O `errors[]` deste `612` descreve a MÁQUINA da origem falhando, e não o alvo não tendo nada?
     *
     * As assinaturas vivem em `consultas.falha_tecnica_612` para que uma origem nova possa ser
     * coberta sem deploy — é a mesma escolha de `consultas.fontes_pausadas`. Comparação sem acento
     * e sem caixa, porque a origem escreve "serviço"/"servico" conforme o portal.
     *
     * @param  array<string,mixed>  $corpo
     */
    private function falhaTecnicaDisfarcada(array $corpo): bool
    {
        $erros = $corpo['errors'] ?? null;

        if (! is_array($erros) || $erros === []) {
            return false;
        }

        $texto = $this->semAcento(implode(' ', array_map('strval', $erros)));

        foreach ((array) config('consultas.falha_tecnica_612', []) as $assinatura) {
            if ($assinatura !== '' && str_contains($texto, $this->semAcento((string) $assinatura))) {
                return true;
            }
        }

        return false;
    }

    private function semAcento(string $texto): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $texto);

        return mb_strtolower($ascii === false ? $texto : $ascii);
    }
}
