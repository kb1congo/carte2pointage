<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Dev\DevDataSeeder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:seed-dev',
    description: 'Crée les paramètres par défaut et les CGU de développement (interdit en production).',
)]
final class SeedDevDataCommand extends Command
{
    public function __construct(
        private readonly DevDataSeeder $seeder,
        private readonly string $appEnv,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ('prod' === $this->appEnv) {
            $io->error('Cette commande est interdite en production : le contenu des CGU v1 doit être validé avant publication.');

            return Command::FAILURE;
        }

        $result = $this->seeder->seed();

        $io->success(sprintf(
            'Données de développement prêtes (version CGU courante : %s%s).',
            $result['terms_version'],
            $result['terms_created'] ? ', créée par cette commande' : ', déjà existante',
        ));

        return Command::SUCCESS;
    }
}
