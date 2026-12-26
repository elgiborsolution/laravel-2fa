<?php

namespace ESolution\Laravel2FA\Console;

use ElgiborSolution\Support\Console\InstallsPackage;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    use InstallsPackage;

    protected $signature = '2fa:install {--force : Overwrite already published files}';

    protected $description = 'Publish the 2FA config and print the next setup steps';

    public function handle(): int
    {
        $this->publishTags(['2fa-config']);
        $this->nextSteps([
            'php artisan migrate (migrations are loaded from the package)',
            "Bind '2fa.sender.sms' / '2fa.sender.whatsapp' in a service provider if you enable those channels",
        ]);

        return self::SUCCESS;
    }
}
