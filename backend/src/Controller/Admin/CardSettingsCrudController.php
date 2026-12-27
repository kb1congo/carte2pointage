<?php

namespace App\Controller\Admin;

use App\Entity\CardSettings;
use App\Entity\User;
use App\Service\Audit\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

final class CardSettingsCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return CardSettings::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Paramètres des cartes')
            ->setEntityLabelInPlural('Paramètres des cartes')
            ->setDefaultSort(['id' => 'ASC'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Paramètres des cartes')
            ->setPageTitle(Crud::PAGE_EDIT, 'Modifier les paramètres des cartes');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->onlyOnIndex(),
            IntegerField::new('minimumWeeklyAmount', 'Minimum 1 semaine (XAF)'),
            IntegerField::new('minimumLongAmount', 'Minimum durée supérieure à 1 semaine (XAF)'),
            IntegerField::new('maxOpenIncompleteCards', 'Maximum de cartes ouvertes non complètes'),
            DateTimeField::new('updatedAt', 'Dernière modification')
                ->setFormat('dd/MM/yyyy HH:mm')
                ->hideOnForm(),
            AssociationField::new('updatedBy', 'Modifié par')
                ->onlyOnDetail(),
        ];
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof CardSettings) {
            parent::updateEntity($entityManager, $entityInstance);

            return;
        }

        $original = $entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance);
        $before = [
            'minimum_weekly_amount' => $original['minimumWeeklyAmount'] ?? null,
            'minimum_long_amount' => $original['minimumLongAmount'] ?? null,
            'max_open_incomplete_cards' => $original['maxOpenIncompleteCards'] ?? null,
        ];

        $actor = $this->getUser();
        $actor = $actor instanceof User ? $actor : null;

        $entityInstance->touchUpdatedAt();
        $entityInstance->setUpdatedBy($actor);
        $entityManager->persist($entityInstance);
        $entityManager->flush();

        $after = [
            'minimum_weekly_amount' => $entityInstance->getMinimumWeeklyAmount(),
            'minimum_long_amount' => $entityInstance->getMinimumLongAmount(),
            'max_open_incomplete_cards' => $entityInstance->getMaxOpenIncompleteCards(),
        ];

        if ($before !== $after) {
            $this->auditLogger->record(
                $actor,
                'card_settings.updated',
                'card_settings',
                (string) $entityInstance->getId(),
                $before,
                $after,
            );
        }
    }
}
