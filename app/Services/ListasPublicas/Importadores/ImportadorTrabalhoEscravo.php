<?php

namespace App\Services\ListasPublicas\Importadores;

use Symfony\Component\Process\Process;

/**
 * Cadastro de Empregadores do MTE ("lista suja"), publicado só em PDF no gov.br.
 *
 * `pdftotext -layout` (poppler, já na imagem) preserva as colunas; quem lê é o
 * {@see TextoCadastroEmpregadores}. A busca é por CPF/CNPJ completo, como a revenda fazia.
 */
class ImportadorTrabalhoEscravo implements ImportadorLista
{
    /** @var array<string,string> texto por caminho do PDF: `versao()` e `linhas()` leem o mesmo arquivo */
    private array $textos = [];

    public function lista(): string
    {
        return 'mte_escravo';
    }

    public function versao(array $arquivos): ?string
    {
        return TextoCadastroEmpregadores::dataAtualizacao($this->texto($arquivos));
    }

    public function linhas(array $arquivos): iterable
    {
        $registros = TextoCadastroEmpregadores::registros($this->texto($arquivos));

        // O PDF tem ~500 linhas. Bem menos é layout novo que o leitor não entende, e publicar isso
        // apagaria a lista em silêncio: melhor falhar a carga e manter a anterior.
        if (count($registros) < (int) config('listas_publicas.mte_escravo.minimo_linhas', 50)) {
            throw new \RuntimeException('O PDF do cadastro do MTE rendeu só '.count($registros).' linhas: layout mudou?');
        }

        $site = (string) config('listas_publicas.sites.mte_escravo');

        foreach ($registros as $r) {
            yield [
                'origem_id' => (string) $r['dados']['id'],
                'nome' => (string) ($r['dados']['nome'] ?? ''),
                'documento' => $r['documento'],
                'dados' => $r['dados'] + ['site_origem' => $site],
            ];
        }
    }

    /** @param array<string,string> $arquivos */
    protected function texto(array $arquivos): string
    {
        $pdf = $arquivos['cadastro_de_empregadores.pdf'];

        if (! isset($this->textos[$pdf])) {
            $processo = new Process(['pdftotext', '-layout', '-enc', 'UTF-8', $pdf, '-']);
            $processo->setTimeout(120)->mustRun();
            $this->textos[$pdf] = $processo->getOutput();
        }

        return $this->textos[$pdf];
    }
}
