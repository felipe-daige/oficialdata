<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteCoberturaUf;
use App\Support\Consultas\CndEstadualAdministrativa;
use App\Support\Uf;

/** Entrada privada da vitrine. O resolver escolhe exclusivamente uma origem própria. */
class CndEstadualPropriaFonte extends CndEstadualApiIndisponivelFonte implements FonteCoberturaUf
{
    /**
     * As 27 UFs com o estado de cada uma, para o mapa do card.
     *
     * Deriva do MESMO par que decide a execução: a tabela de caminhos e o gate técnico de cada
     * origem (certificado, URL do formulário, solver de captcha). Uma UF listada como atendida mas
     * com a origem desconfigurada sai como `homologacao`, não como disponível — o mapa não promete
     * o que a infraestrutura não sustenta neste momento.
     */
    public function coberturaPorUf(): array
    {
        $resolver = app(CaminhoDiretoResolver::class);
        $mapa = [];
        foreach (Uf::TODAS as $uf) {
            if (isset(CndEstadualAdministrativa::UFS_EM_HOMOLOGACAO[$uf])) {
                $mapa[$uf] = ['estado' => self::HOMOLOGACAO, 'nota' => CndEstadualAdministrativa::UFS_EM_HOMOLOGACAO[$uf] ?: null];

                continue;
            }
            if (! in_array($uf, CndEstadualAdministrativa::UFS_COM_CAMINHO, true)) {
                $mapa[$uf] = ['estado' => self::INDISPONIVEL, 'nota' => null];

                continue;
            }
            $efetiva = $resolver->efetiva($this, ['uf' => $uf]);
            // Sem nota: o rodapé do mapa já diz o que é homologação, e a linha não deve expor
            // detalhe de infraestrutura (certificado, URL, solver) a quem só quer saber se compra.
            $mapa[$uf] = ['estado' => $efetiva !== $this && $efetiva->pronta() ? self::DISPONIVEL : self::HOMOLOGACAO, 'nota' => null];
        }

        return $mapa;
    }

    public function chave(): string
    {
        return CndEstadualAdministrativa::CHAVE;
    }

    public function provider(): string
    {
        return 'cnd_estadual_propria';
    }

    public function pronta(): bool
    {
        return CndEstadualAdministrativa::permitida();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return $status === 'nao_aplicavel'
            ? [$this->chave() => ['status' => 'INDISPONIVEL', 'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([])],
                'consultas_realizadas' => [$this->chave()]]
            : [];
    }
}
