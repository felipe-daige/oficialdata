<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJAL — eproc (1º grau). Divide o tribunal com o e-SAJ ({@see TjalEsajPrimeiroGrauFonte}): o
 * tribunal migra unidade por unidade desde 20/07/2026 (o 1º Juizado Especial Cível da Capital foi o
 * primeiro), e o SAJ segue com o legado. Existe porque a certidão de distribuição do próprio TJAL
 * declara, por escrito, que NÃO contempla processos do Sistema Eproc — ou seja, o acervo do estado
 * está partido e a nossa descoberta por documento falava com um lado só.
 *
 * 🔴 **NASCE FECHADA, por medição de 02/11/2026.** O balanceador do TJAL (`awselb/2.0`) devolve
 * `403` em todo caminho dos dois graus para o nosso egresso — raiz, `externo_controlador.php`,
 * imagem e favicon — enquanto `eproc1g.tjac.jus.br` responde `200` do MESMO egresso. Por isso o
 * portal está marcado `via_proxy_residencial`, o que faz `Egresso::pronto()` exigir a saída
 * residencial, e `pronta()` continua `false` até alguém: (1) provar o acesso por aquela saída e
 * (2) ligar `EPROC_TJAL_1G_HABILITADO` e liberar a chave em `advocacia.fontes_publicas_liberadas`.
 * Sem isso a fonte não aparece no catálogo e não é vendida.
 *
 * ⚠️ Sem `FonteReconheceNumero` e com `prefixosDoSequencial()` vazio: em 300 publicações recentes do
 * TJAL no DJEN não houve sequencial `5…` (99,7% começa com `0`), então não existe prefixo MEDIDO
 * para esta fonte disputar número com o e-SAJ. Declarar um chute mandaria leitura por número para o
 * acervo errado.
 *
 * Estado e provas: `docs/provedores/tjal/eproc-smokes.md`.
 */
class TjalEprocPrimeiroGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjal_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjal';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Alagoas';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.02'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
