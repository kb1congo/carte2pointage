<?php

namespace App\Controller\Admin;

use App\Entity\TermsVersion;
use App\Entity\User;
use App\Service\Audit\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class TermsVersionCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return TermsVersion::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Version des CGU')
            ->setEntityLabelInPlural('Versions des CGU')
            ->setDefaultSort(['effectiveAt' => 'DESC'])
            ->setPageTitle(Crud::PAGE_NEW, 'Publier une nouvelle version des CGU');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->onlyOnDetail(),
            TextField::new('version', 'Version')->setHelp('Exemple : v1, v2… La publication est immédiate.'),
            TextareaField::new('content', 'Contenu')
                ->setFormTypeOption('attr', ['rows' => 18])
                ->hideOnIndex(),
            TextField::new('contentHash', 'Empreinte SHA-256')
                ->onlyOnDetail(),
            DateTimeField::new('effectiveAt', 'Date d’effet (UTC)')
                ->setFormat('dd/MM/yyyy HH:mm:ss')
                ->hideOnForm(),
            DateTimeField::new('createdAt', 'Créée le (UTC)')
                ->setFormat('dd/MM/yyyy HH:mm:ss')
                ->hideOnIndex()
                ->hideOnForm(),
        ];
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof TermsVersion) {
            parent::persistEntity($entityManager, $entityInstance);

            return;
        }

        $actor = $this->getUser();
        $actor = $actor instanceof User ? $actor : null;

        $entityInstance->finalizePublication(
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            $actor,
        );

        $entityManager->persist($entityInstance);
        $entityManager->flush();

        $this->auditLogger->record(
            $actor,
            'terms.published',
            'terms_version',
            (string) $entityInstance->getId(),
            null,
            [
                'version' => $entityInstance->getVersion(),
                'content_hash' => $entityInstance->getContentHash(),
                'effective_at' => $entityInstance->getEffectiveAt()->format(\DATE_ATOM),
            ],
        );
    }
}
