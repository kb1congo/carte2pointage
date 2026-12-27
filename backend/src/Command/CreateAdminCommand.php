<?php

namespace App\Command;

use App\Entity\User;
use App\Exception\ApiException;
use App\Repository\UserRepository;
use App\Service\Audit\AuditLogger;
use App\Service\Auth\PhoneNormalizer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Crée le premier compte administrateur.',
)]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly PhoneNormalizer $phoneNormalizer,
        private readonly AuditLogger $auditLogger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Création du premier administrateur');

        $name = trim((string) $io->ask('Nom complet'));
        if (strlen($name) < 2) {
            $io->error('Le nom doit contenir au moins 2 caractères.');

            return Command::FAILURE;
        }

        $rawPhone = (string) $io->ask('Numéro de téléphone');
        try {
            $phone = $this->phoneNormalizer->normalize($rawPhone);
        } catch (ApiException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if (null !== $this->users->findOneByPhone($phone)) {
            $io->error('Un compte existe déjà avec ce numéro de téléphone.');

            return Command::FAILURE;
        }

        $password = (string) $io->askHidden('Mot de passe (8 caractères minimum)');
        if (strlen($password) < 8) {
            $io->error('Le mot de passe doit contenir au moins 8 caractères.');

            return Command::FAILURE;
        }

        $confirmation = (string) $io->askHidden('Confirmer le mot de passe');
        if ($password !== $confirmation) {
            $io->error('Les mots de passe ne correspondent pas.');

            return Command::FAILURE;
        }

        $user = (new User())
            ->setName($name)
            ->setPhone($phone)
            ->setRoles(['ROLE_ADMIN'])
            ->setPhoneVerifiedAt(new \DateTimeImmutable())
            ->setStatus(User::STATUS_ACTIVE);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->auditLogger->record(null, 'admin.created', 'user', (string) $user->getId(), null, [
            'name' => $user->getName(),
            'phone' => $user->getPhone(),
            'roles' => $user->getRoles(),
        ]);

        $io->success(sprintf('Administrateur créé : %s (%s).', $user->getName(), $user->getPhone()));

        return Command::SUCCESS;
    }
}
