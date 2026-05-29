<?php

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/PricingConfig.php';
require_once __DIR__ . '/src/helpers.php';

$loadDir = function (string $dir, ?array $orderFirst = null): void {
    if ($orderFirst) {
        foreach ($orderFirst as $file) {
            require_once $dir . '/' . $file;
        }
    }
    foreach (glob($dir . '/*.php') as $file) {
        require_once $file;
    }
};

$loadDir(__DIR__ . '/src/Mail', ['MailerInterface.php']);
$loadDir(__DIR__ . '/src/Session');
$loadDir(__DIR__ . '/src/Auth');
$loadDir(__DIR__ . '/src/User');
$loadDir(__DIR__ . '/src/Order');
$loadDir(__DIR__ . '/src/Pricing');
$loadDir(__DIR__ . '/src/Remise');
$loadDir(__DIR__ . '/src/Report');
$loadDir(__DIR__ . '/src/Presentation');

require_once __DIR__ . '/src/CommandeManager.php';
require_once __DIR__ . '/src/UserManager.php';
require_once __DIR__ . '/src/ProduitManager.php';
require_once __DIR__ . '/src/RapportManager.php';

$mailer = new LoggingMailer(new PhpMailAdapter());
$sessions = new SessionManager();
$sessions->ensureStarted();

$userRepo = new UserRepository($db);

$orderCreation = new OrderCreationService(
    new OrderValidator($db),
    new CartPricingService($db),
    new OrderRepository($db),
    new StockService($db),
    new PromoCodeService($db),
    new StockAlertMailer($mailer),
    new OrderConfirmationMailer($mailer),
    new UserStatsUpdater($db),
);

$categoryStrategies = [
    new ElectroniquePricingStrategy(),
    new VetementsPricingStrategy(),
    new AlimentairePricingStrategy(),
    new LivresPricingStrategy(),
    new DefaultCategoryPricingStrategy(),
];

$productFormatters = [
    'html' => new ProductReportHtmlFormatter(),
    'csv'  => new ProductReportCsvFormatter(),
    'json' => new ProductReportJsonFormatter(),
];

return [
    'db'      => $db,
    'mailer'  => $mailer,
    'sessions'=> $sessions,
    'um'      => new UserManager(
        $db,
        $mailer,
        $sessions,
        new RegistrationValidator(),
        $userRepo,
        new WelcomeMailer($mailer),
        new Authenticator($userRepo),
        new PasswordChangeMailer($mailer),
        new ResetTokenRepository($db),
        new ResetPasswordMailer($mailer),
    ),
    'cm'      => new CommandeManager($db, $mailer, $orderCreation, new InvoiceHtmlRenderer()),
    'pm'      => new ProduitManager($db, $categoryStrategies, new ClientPricingService()),
    'rm'      => new RapportManager(
        $db,
        new MonthlyMetricsCollector($db),
        new CsvMonthlyReportFormatter(),
        new ReportMailer($mailer),
        $productFormatters,
    ),
];
