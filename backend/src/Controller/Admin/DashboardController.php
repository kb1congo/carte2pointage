<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Carte de Pointage — Administration');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-home');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users');
        yield MenuItem::linkTo(CardSettingsCrudController::class, 'Paramètres des cartes', 'fa fa-sliders');
        yield MenuItem::linkTo(TermsVersionCrudController::class, 'CGU', 'fa fa-file-contract');
        yield MenuItem::linkTo(PaymentCrudController::class, 'Paiements', 'fa fa-money-bill');
        yield MenuItem::linkTo(WebhookEventCrudController::class, 'Événements webhook', 'fa fa-plug');
        yield MenuItem::linkTo(PaymentAnomalyCrudController::class, 'Anomalies de paiement', 'fa fa-triangle-exclamation');
    }
}
