<?php

namespace App\Controller\Admin;

use App\Entity\WebhookEvent;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CodeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Lecture seule des événements webhook reçus (journal d'idempotence).
 */
final class WebhookEventCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return WebhookEvent::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Événement webhook')
            ->setEntityLabelInPlural('Événements webhook')
            ->setDefaultSort(['id' => 'DESC'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Événements webhook')
            ->setPageTitle(Crud::PAGE_DETAIL, 'Détail de l’événement webhook');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->onlyOnIndex(),
            TextField::new('provider', 'Fournisseur'),
            TextField::new('status', 'Statut'),
            TextField::new('externalEventId', 'Identifiant événement'),
            CodeField::new('dedupKey', 'Clé de déduplication')->onlyOnDetail(),
            AssociationField::new('paymentIntent', 'Intention'),
            AssociationField::new('payment', 'Paiement'),
            TextField::new('errorMessage', 'Erreur'),
            DateTimeField::new('receivedAt', 'Reçu le')
                ->setFormat('dd/MM/yyyy HH:mm')
                ->hideOnForm(),
            DateTimeField::new('processedAt', 'Traité le')
                ->setFormat('dd/MM/yyyy HH:mm')
                ->hideOnForm(),
            CodeField::new('payload', 'Payload brut')->onlyOnDetail(),
        ];
    }
}
