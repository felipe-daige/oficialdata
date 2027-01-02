<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;

/**
 * Roteador da certidão de débitos do IMÓVEL (`cnd_imovel_municipal`) pelo sistema da prefeitura.
 *
 * A fonte é uma só (mesma chave, preço e vitrine); quem muda de cidade para cidade é o sistema
 * municipal, lido do mapa `consultas.cnd_imovel_municipal.municipios` e passado em `sistema`.
 * Existe porque `Fonte::provider()` não recebe o alvo, e o `CaminhoDiretoResolver` troca revenda
 * por caminho próprio, o que pediria uma chave por cidade.
 *
 * Sistema novo = um driver aqui. Cidade nova num sistema já atendido = uma linha no mapa.
 */
class PrefeituraImovelProvider implements ConsultaProvider
{
    public function __construct(
        private ?TributosWebProvider $tributosWeb = null,
        private ?PbhCndOnlineProvider $pbh = null,
        private ?SpCertidaoImovelProvider $sp = null,
        private ?RioCertidaoFiscalProvider $rio = null,
        private ?BethaCidadaoWebProvider $betha = null,
        private ?ConamCidadaoProvider $conam = null,
        private ?EcidadeImovelProvider $ecidade = null,
        private ?CetilCidadaoProvider $cetil = null,
        private ?CampinasCertidoesWebProvider $campinas = null,
        private ?SiapEgovImovelProvider $siap = null,
        private ?DsfSiatImovelProvider $dsf = null,
        private ?VitoriaTributarioProvider $vitoria = null,
        private ?ThemaGrpImovelProvider $grp = null,
        private ?StmSaoLuisProvider $saoLuis = null,
    ) {}

    public function nome(): string
    {
        return 'prefeitura_imovel';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $driver = match ((string) ($params['sistema'] ?? '')) {
            'tributos_web' => $this->tributosWeb ??= app(TributosWebProvider::class),
            'pbh_cnd_online' => $this->pbh ??= app(PbhCndOnlineProvider::class),
            'sp_certidao_anonima' => $this->sp ??= app(SpCertidaoImovelProvider::class),
            'rio_certidao_fiscal' => $this->rio ??= app(RioCertidaoFiscalProvider::class),
            'betha_cidadao_web' => $this->betha ??= app(BethaCidadaoWebProvider::class),
            'conam_cidadao' => $this->conam ??= app(ConamCidadaoProvider::class),
            'ecidade_matricula' => $this->ecidade ??= app(EcidadeImovelProvider::class),
            'cetil_cidadao' => $this->cetil ??= app(CetilCidadaoProvider::class),
            'campinas_certidoes_web' => $this->campinas ??= app(CampinasCertidoesWebProvider::class),
            'siap_egov' => $this->siap ??= app(SiapEgovImovelProvider::class),
            'dsf_siat' => $this->dsf ??= app(DsfSiatImovelProvider::class),
            'vitoria_tributario' => $this->vitoria ??= app(VitoriaTributarioProvider::class),
            'thema_grp' => $this->grp ??= app(ThemaGrpImovelProvider::class),
            'stm_sao_luis' => $this->saoLuis ??= app(StmSaoLuisProvider::class),
            default => null,
        };

        if ($driver === null) {
            $mensagem = 'O sistema da prefeitura deste município não está configurado para a certidão do imóvel.';

            return new RespostaProvider('fatal', 0, ['mensagem' => $mensagem], $mensagem, billable: false, price: 0.0);
        }

        return $driver->consultar($slug, $params);
    }
}
