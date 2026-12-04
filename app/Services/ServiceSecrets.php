<?php

namespace App\Services;

use App\Models\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** SMTP transport credentials are separate from user login passwords. */
class ServiceSecrets
{
    private function path(): string
    {
        $id=app(\App\Tenancy\CompanyContext::class)->id;
        return ($id && $id!==1 ? 'companies/'.$id.'/' : '').'integration-secrets/smtp.enc';
    }
    public function storeSmtp(#[\SensitiveParameter] string $secret): void
    {
        Storage::disk('personal')->put($this->path(), Crypt::encryptString($secret));
    }

    public function smtp(Settings $settings): ?string
    {
        if (filled($settings->getRawOriginal('settings_pwd'))) {
            $this->storeSmtp($settings->getRawOriginal('settings_pwd'));
            DB::table('settings')->where('settings_id', $settings->settings_id)->update(['settings_pwd' => '']);
            $settings->settings_pwd = '';
        }

        return Storage::disk('personal')->exists($this->path())
            ? Crypt::decryptString(Storage::disk('personal')->get($this->path()))
            : config('mail.mailers.smtp.password');
    }
}
