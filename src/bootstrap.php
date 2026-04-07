<?php

namespace App;

require_once __DIR__ . '/../vendor/autoload.php';

$config = require_once __DIR__ . '/../config/mcp.php';

$container = new Container($config);

// Register PDO singleton
$container->set('pdo', function (Container $c) {
    $dbConfig = $c->getConfig()['db'];
    return new \PDO(
        $dbConfig['dsn'],
        $dbConfig['user'],
        $dbConfig['pass'],
        $dbConfig['options']
    );
});

// Register Services (stub placeholders for now)
$container->set('article_service', function (Container $c) {
    return new Services\ArticleService($c->get('pdo'));
});

$container->set('category_service', function (Container $c) {
    return new Services\CategoryService($c->get('pdo'));
});

$container->set('tag_library_service', function (Container $c) {
    return new Services\TagLibraryService($c->get('pdo'));
});

$container->set('seo_audit_service', function (Container $c) {
    return new Services\SeoAuditService($c->get('pdo'));
});

$container->set('infra_service', function (Container $c) {
    return new Services\InfraService($c->get('pdo'));
});

return $container;
