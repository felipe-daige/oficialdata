<?php

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\BethaCidadaoWebProvider;
use App\Services\Consultas\Providers\CampinasCertidoesWebProvider;
use App\Services\Consultas\Providers\CetilCidadaoProvider;
use App\Services\Consultas\Providers\ConamCidadaoProvider;
use App\Services\Consultas\Providers\DsfSiatImovelProvider;
use App\Services\Consultas\Providers\EcidadeImovelProvider;
use App\Services\Consultas\Providers\PbhCndOnlineProvider;
use App\Services\Consultas\Providers\PrefeituraImovelProvider;
use App\Services\Consultas\Providers\RioCertidaoFiscalProvider;
use App\Services\Consultas\Providers\SiapEgovImovelProvider;
use App\Services\Consultas\Providers\SpCertidaoImovelProvider;
use App\Services\Consultas\Providers\ThemaGrpImovelProvider;
use App\Services\Consultas\Providers\TributosWebProvider;
use App\Services\Consultas\Providers\VitoriaTributarioProvider;

/**
 * Roteador da certidão do imóvel: a fonte é uma só e o sistema da prefeitura (lido do mapa de
 * municípios) escolhe o driver. Sistema fora da lista é erro de configuração, nunca chamada.
 */
function roteadorComFakes(?array &$chamadas = null): PrefeituraImovelProvider
{
    $chamadas = [];
    $fake = function (string $rotulo) use (&$chamadas) {
        return new class($rotulo, $chamadas) extends TributosWebProvider
        {
            private mixed $chamadas;

            public function __construct(private string $rotulo, array &$chamadas)
            {
                $this->chamadas = &$chamadas;
            }

            public function consultar(string $slug, array $params): RespostaProvider
            {
                $this->chamadas[] = $this->rotulo;

                return new RespostaProvider('sucesso', 200, ['de' => $this->rotulo]);
            }
        };
    };

    $pbh = new class($chamadas) extends PbhCndOnlineProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'pbh';

            return new RespostaProvider('sucesso', 200, ['de' => 'pbh']);
        }
    };

    $sp = new class($chamadas) extends SpCertidaoImovelProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'sp';

            return new RespostaProvider('sucesso', 200, ['de' => 'sp']);
        }
    };

    $rio = new class($chamadas) extends RioCertidaoFiscalProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'rio';

            return new RespostaProvider('sucesso', 200, ['de' => 'rio']);
        }
    };

    $betha = new class($chamadas) extends BethaCidadaoWebProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'betha';

            return new RespostaProvider('sucesso', 200, ['de' => 'betha']);
        }
    };

    $conam = new class($chamadas) extends ConamCidadaoProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'conam';

            return new RespostaProvider('sucesso', 200, ['de' => 'conam']);
        }
    };

    $ecidade = new class($chamadas) extends EcidadeImovelProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'ecidade';

            return new RespostaProvider('sucesso', 200, ['de' => 'ecidade']);
        }
    };

    $cetil = new class($chamadas) extends CetilCidadaoProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'cetil';

            return new RespostaProvider('sucesso', 200, ['de' => 'cetil']);
        }
    };

    $campinas = new class($chamadas) extends CampinasCertidoesWebProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'campinas';

            return new RespostaProvider('sucesso', 200, ['de' => 'campinas']);
        }
    };

    $siap = new class($chamadas) extends SiapEgovImovelProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'siap';

            return new RespostaProvider('sucesso', 200, ['de' => 'siap']);
        }
    };

    $dsf = new class($chamadas) extends DsfSiatImovelProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'dsf';

            return new RespostaProvider('sucesso', 200, ['de' => 'dsf']);
        }
    };

    $vitoria = new class($chamadas) extends VitoriaTributarioProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'vitoria';

            return new RespostaProvider('sucesso', 200, ['de' => 'vitoria']);
        }
    };

    $grp = new class($chamadas) extends ThemaGrpImovelProvider
    {
        private mixed $chamadas;

        public function __construct(array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = 'grp';

            return new RespostaProvider('sucesso', 200, ['de' => 'grp']);
        }
    };

    return new PrefeituraImovelProvider($fake('tbw'), $pbh, $sp, $rio, $betha, $conam, $ecidade, $cetil, $campinas, $siap, $dsf, $vitoria, $grp);
}

it('delega pelo sistema', function () {
    $roteador = roteadorComFakes($chamadas);

    expect($roteador->nome())->toBe('prefeitura_imovel')
        ->and($roteador->consultar('x', ['sistema' => 'pbh_cnd_online'])->raw['de'])->toBe('pbh')
        ->and($roteador->consultar('x', ['sistema' => 'sp_certidao_anonima'])->raw['de'])->toBe('sp')
        ->and($roteador->consultar('x', ['sistema' => 'tributos_web'])->raw['de'])->toBe('tbw')
        ->and($roteador->consultar('x', ['sistema' => 'rio_certidao_fiscal'])->raw['de'])->toBe('rio')
        ->and($roteador->consultar('x', ['sistema' => 'betha_cidadao_web'])->raw['de'])->toBe('betha')
        ->and($roteador->consultar('x', ['sistema' => 'conam_cidadao'])->raw['de'])->toBe('conam')
        ->and($roteador->consultar('x', ['sistema' => 'ecidade_matricula'])->raw['de'])->toBe('ecidade')
        ->and($roteador->consultar('x', ['sistema' => 'cetil_cidadao'])->raw['de'])->toBe('cetil')
        ->and($roteador->consultar('x', ['sistema' => 'campinas_certidoes_web'])->raw['de'])->toBe('campinas')
        ->and($roteador->consultar('x', ['sistema' => 'siap_egov'])->raw['de'])->toBe('siap')
        ->and($roteador->consultar('x', ['sistema' => 'dsf_siat'])->raw['de'])->toBe('dsf')
        ->and($roteador->consultar('x', ['sistema' => 'vitoria_tributario'])->raw['de'])->toBe('vitoria')
        ->and($roteador->consultar('x', ['sistema' => 'thema_grp'])->raw['de'])->toBe('grp')
        ->and($chamadas)->toBe(['pbh', 'sp', 'tbw', 'rio', 'betha', 'conam', 'ecidade', 'cetil', 'campinas', 'siap', 'dsf', 'vitoria', 'grp']);
});

it('sistema desconhecido é fatal e não chama ninguém', function () {
    $roteador = roteadorComFakes($chamadas);

    $resposta = $roteador->consultar('x', ['sistema' => 'betha']);

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->mensagem)->not->toContain('—')
        ->and($chamadas)->toBe([]);
});
