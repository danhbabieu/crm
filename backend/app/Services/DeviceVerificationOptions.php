<?php

namespace App\Services;

use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Webauthn\PublicKeyCredentialRequestOptions;

class DeviceVerificationOptions extends GenerateVerificationOptions
{
    public function __invoke(?PasskeyUser $user = null): PublicKeyCredentialRequestOptions
    {
        return parent::__invoke($user ?? DeviceAdmission::known(request())?->user);
    }
}
