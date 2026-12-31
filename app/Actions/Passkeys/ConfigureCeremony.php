<?php

namespace App\Actions\Passkeys;

use Spatie\LaravelPasskeys\Actions\ConfigureCeremonyStepManagerFactoryAction;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;

/**
 * Accept passkeys used on this site only. By default any https subdomain of
 * it would do.
 */
class ConfigureCeremony extends ConfigureCeremonyStepManagerFactoryAction
{
    public function execute(): CeremonyStepManagerFactory
    {
        $factory = parent::execute();
        $factory->setAllowedOrigins($this->origins());

        return $factory;
    }

    /**
     * APP_URL, and its https form because the app forces https on its URLs.
     *
     * @return list<string>
     */
    protected function origins(): array
    {
        $url = parse_url(config('app.url'));
        $host = $url['host'].(isset($url['port']) ? ':'.$url['port'] : '');

        return array_values(array_unique([($url['scheme'] ?? 'https').'://'.$host, 'https://'.$host]));
    }
}
