<?php

// Executa o endpoint em outro processo porque o download encerra a requisição com exit.
$source = realpath(__DIR__ . '/../../src/core') ?: realpath(__DIR__ . '/../../../src/core');
spl_autoload_register(function (string $class) use ($source): void {
    if (str_starts_with($class, 'MapasCulturais\\')) {
        $path = $source . '/' . str_replace('\\', '/', substr($class, 15)) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    }
});

$scenario = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$exportPDF = $scenario['exportPDF'] ?? false;
if ($exportPDF) {
    $vendor = getenv('COMPOSER_VENDOR_DIR') ?: dirname($source, 2) . '/vendor';
    require $vendor . '/autoload.php';
}

$makeFile = static fn (string $path) => (object) [
    'path' => $path,
    'name' => basename($path),
    'mimeType' => $scenario['mimeTypes'][$path] ?? 'application/pdf',
];

$opportunities = [];
foreach ($scenario['phases'] as $phase) {
    $opportunities[$phase['id']] = (object) [
        'id' => $phase['id'],
        'name' => $phase['name'],
        'isDataCollection' => $phase['isDataCollection'] ?? true,
    ];
}
$first = reset($opportunities);
foreach ($opportunities as $opportunity) {
    $opportunity->firstPhase = $first;
    $opportunity->allPhases = array_values(array_intersect_key(
        $opportunities,
        array_flip($scenario['phaseIds'] ?? array_keys($opportunities))
    ));
}

$registrations = [];
foreach ($scenario['registrations'] as $data) {
    $data['opportunity'] = $opportunities[$data['opportunity']];
    foreach ($data['files'] as &$files) {
        $files = is_array($files)
            ? array_map($makeFile, $files)
            : $makeFile($files);
    }
    unset($files);
    $registrations[] = new class($data) extends \MapasCulturais\Entities\Registration {
        public function __construct(private array $data) {
            $this->id = $data['id'];
            $this->number = $data['number'];
        }

        public function __get($name) {
            return $this->data[$name] ?? null;
        }

        public function canUser($action, $userOrAgent = null) {
            return $this->data['canView'] ?? true;
        }

        public function checkPermission($action, $userOrAgent = null) {
            if (!$this->canUser($action, $userOrAgent)) {
                throw new \RuntimeException('Permission denied');
            }
        }
    };
}

$repository = new class($registrations) {
    public function __construct(private array $registrations) {}

    public function findBy(array $criteria): array {
        return array_values(array_filter($this->registrations, function ($registration) use ($criteria) {
            foreach ($criteria as $key => $value) {
                if (is_array($value) ? !in_array($registration->$key, $value, true) : $registration->$key !== $value) {
                    return false;
                }
            }
            return true;
        }));
    }
};

// A aplicação não precisa ser inicializada: autenticação e persistência são isoladas neste teste.
$app = (new ReflectionClass(\MapasCulturais\App::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(\MapasCulturais\App::class, '_instances'))->setValue(null, ['web' => $app]);
if ($exportPDF) {
    $app->view = new class extends \MapasCulturais\Theme {
        public function __construct() {}
        protected function _init() {}
        public function register() {}
        public function getVersion() {}

        public function partialRender($__template, $__data = [], $_is_part = false) {
            return '<h1>' . htmlspecialchars($__data['registration']->number) . '</h1>';
        }
    };
}
$GLOBALS['i18n']['default'] = new class {
    public function translate($text) {
        return $text;
    }
};
\MapasCulturais\i::$replacements = [];

$controller = new class($registrations[$scenario['requested']], $repository) extends \MapasCulturais\Controllers\Registration {
    public function __construct(private $registration, private $registrationRepository) {}

    public function __get($name) {
        return match ($name) {
            'requestedEntity' => $this->registration,
            'repository' => $this->registrationRepository,
            default => null,
        };
    }

    public function requireAuthentication(string $redirect_url = null) {}

    public function json($data, $status = 200) {
        echo json_encode(['status' => $status, 'data' => $data], JSON_THROW_ON_ERROR);
        exit;
    }
};
if ($exportPDF) {
    $controller->GET_exportPDF();
} else {
    $controller->GET_createZipFiles();
}
