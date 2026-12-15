<?php

/** @noinspection ALL */

declare(strict_types=1);

/*
 * East Paas.
 *
 * LICENSE
 *
 * This source file is subject to the 3-Clause BSD license
 * it is available in LICENSE file at the root of this package
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to richard@teknoo.software so we can send you a copy immediately.
 *
 *
 * @copyright   Copyright (c) EIRL Richard Déloge (https://deloge.io - richard@deloge.io)
 * @copyright   Copyright (c) SASU Teknoo Software (https://teknoo.software - contact@teknoo.software)
 *
 * @link        https://teknoo.software/east-collection/paas Project website
 *
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */

namespace Teknoo\Tests\East\Paas\Behat;

use Behat\Behat\Context\Context;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Closure;
use DateTime;
use DateTimeZone;
use DI\Container as DiContainer;
use Doctrine\ODM\MongoDB\Query\Builder as QueryBuilder;
use Doctrine\ODM\MongoDB\Query\Query;
use Doctrine\ODM\MongoDB\Repository\DocumentRepository;
use Doctrine\Persistence\Mapping\ClassMetadata;
use Doctrine\Persistence\Mapping\ClassMetadataFactory;
use Doctrine\Persistence\ObjectManager;
use Exception;
use JsonException;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use phpseclib4\Crypt\RSA;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\MockObject\Generator\Generator;
use PHPUnit\Framework\MockObject\Rule\AnyInvokedCount as AnyInvokedCountMatcher;
use ReflectionObject;
use RuntimeException;
use SensitiveParameter;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder as SfContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Process\Process;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Teknoo\DI\SymfonyBridge\DIBridgeBundle;
use Teknoo\East\Common\Contracts\Object\ObjectInterface;
use Teknoo\East\Common\Object\User;
use Teknoo\East\CommonBundle\TeknooEastCommonBundle;
use Teknoo\East\Foundation\Time\DatesService;
use Teknoo\East\FoundationBundle\EastFoundationBundle;
use Teknoo\East\Paas\Cluster\Directory;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Expose\Transport;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Value\DefaultsBag;
use Teknoo\East\Paas\Compilation\Compiler\FeaturesRequirement\Set;
use Teknoo\East\Paas\Compilation\Compiler\FeaturesRequirementCompiler;
use Teknoo\East\Paas\Contracts\Cluster\DriverInterface;
use Teknoo\East\Paas\Contracts\Compilation\CompiledDeployment\BuilderInterface;
use Teknoo\East\Paas\Contracts\Compilation\CompiledDeploymentInterface;
use Teknoo\East\Paas\Contracts\Compilation\ConductorInterface;
use Teknoo\East\Paas\Contracts\Compilation\FeaturesRequirement\ValidatorInterface;
use Teknoo\East\Paas\Contracts\Hook\HooksCollectionInterface;
use Teknoo\East\Paas\Contracts\Job\JobUnitInterface;
use Teknoo\East\Paas\Contracts\Object\IdentityInterface;
use Teknoo\East\Paas\Contracts\Object\SourceRepositoryInterface;
use Teknoo\East\Paas\Contracts\Recipe\Step\Job\DispatchResultInterface;
use Teknoo\East\Paas\Contracts\Repository\CloningAgentInterface;
use Teknoo\East\Paas\Contracts\Workspace\FileInterface;
use Teknoo\East\Paas\Contracts\Workspace\JobWorkspaceInterface;
use Teknoo\East\Paas\Infrastructures\DockerCompose\Contracts\RunnerInterface;
use Teknoo\East\Paas\Infrastructures\DockerCompose\Contracts\Transcriber\TranscriberCollectionInterface;
use Teknoo\East\Paas\Infrastructures\DockerCompose\Driver as DockerComposeDriver;
use Teknoo\East\Paas\Infrastructures\DockerCompose\RunnerFactory;
use Teknoo\East\Paas\Infrastructures\DockerCompose\SymfonyProcessRunner;
use Teknoo\East\Paas\Infrastructures\Doctrine\Object\ODM\Account;
use Teknoo\East\Paas\Infrastructures\Doctrine\Object\ODM\Job;
use Teknoo\East\Paas\Infrastructures\Doctrine\Object\ODM\Project;
use Teknoo\East\Paas\Infrastructures\EastPaasBundle\TeknooEastPaasBundle;
use Teknoo\East\Paas\Infrastructures\Image\Contracts\ProcessFactoryInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Contracts\ClientFactoryInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Contracts\ScopedClientFactoryInterface;
use Teknoo\East\Paas\Infrastructures\PhpSecLib\Configuration\Algorithm;
use Teknoo\East\Paas\Job\History\SerialGenerator;
use Teknoo\East\Paas\Object\AccountQuota;
use Teknoo\East\Paas\Object\Cluster;
use Teknoo\East\Paas\Object\ClusterCredentials;
use Teknoo\East\Paas\Object\Environment;
use Teknoo\East\Paas\Object\GitRepository;
use Teknoo\East\Paas\Object\History;
use Teknoo\East\Paas\Object\ImageRegistry;
use Teknoo\East\Paas\Object\Job as OriJob;
use Teknoo\East\Paas\Object\Project as OriProject;
use Teknoo\East\Paas\Object\XRegistryAuth;
use Teknoo\Immutable\ImmutableTrait;
use Teknoo\Kubernetes\Client;
use Teknoo\Kubernetes\Model\Model;
use Teknoo\Kubernetes\Repository\Repository;
use Teknoo\Kubernetes\RepositoryRegistry;
use Teknoo\Recipe\Promise\PromiseInterface;
use Traversable;

use function array_filter;
use function array_map;
use function array_values;
use function base64_encode;
use function basename;
use function ceil;
use function dirname;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_dir;
use function is_readable;
use function json_decode;
use function json_encode;
use function ksort;
use function microtime;
use function mkdir;
use function preg_match;
use function preg_replace;
use function random_int;
use function reset;
use function rmdir;
use function round;
use function scandir;
use function str_ends_with;
use function str_repeat;
use function str_replace;
use function strlen;
use function strtolower;
use function substr;
use function sys_get_temp_dir;
use function trim;
use function uniqid;
use function unlink;
use function var_export;
use function version_compare;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const PHP_EOL;

/**
 * Defines application features from the specific context.
 */
class FeatureContext implements Context
{
    public const int STR_REPEAT_FOR_SIMULATION = 100000;

    /**
     * Deterministic name of the private directory where the real RunnerFactory materializes the SSH private key in
     * the in-memory workspace, so the "--private-key" argument passed to `ansible-playbook` is assertable.
     */
    private const string COMPOSE_CREDENTIALS_DIR = 'east-paas-ansible-behat';

    /**
     * Path of the SSH private key materialized by the real RunnerFactory, relative to the in-memory workspace
     */
    private const string COMPOSE_KEY_FILE = self::COMPOSE_CREDENTIALS_DIR . '/id_key';

    /**
     * Timeout given to the real RunnerFactory; asserted to prove it reaches the Process factory.
     */
    private const float COMPOSE_ANSIBLE_TIMEOUT = 300.0;

    /**
     * SSH private key carried by the docker-compose ClusterCredentials; asserted after the real
     * RunnerFactory materialized it into the workspace filesystem.
     */
    private const string COMPOSE_SSH_PRIVATE_KEY = "-----BEGIN OPENSSH PRIVATE KEY-----\nb3BlbnNzaC1rZXktdjEBEHAT\n-----END OPENSSH PRIVATE KEY-----\n";

    /**
     * SSH login of the docker-compose ClusterCredentials, resolved by the real RunnerFactory into the
     * "--user" argument.
     */
    private const string COMPOSE_SSH_USER = 'deployer';

    /**
     * Host part of the docker-compose cluster address, rendered into the Ansible inventory.
     */
    private const string COMPOSE_SSH_HOST = 'docker-host.behat.test';

    private ?KernelInterface $kernel = null;

    private ?Container $sfContainer = null;

    private ?ObjectManager $objectManager = null;

    /**
     * @var DocumentRepository[]
     */
    private array $repositories = [];

    /**
     * @var array<ObjectInterface>
     */
    private static array $objects = [];

    /** ARGUMENTS */

    private ?string $accountId = null;

    private ?Account $account = null;

    private static ?string $projectName = null;

    private static string $projectPrefix = '';

    private ?string $projectId = null;

    private ?Project $project = null;

    private ?string $jobDate = null;

    private array $quotasAllowed;

    private static string $quotasDefined = '';

    private static string $ingressProvider = '';

    private static bool $jobsDefined = false;

    private static bool $sharedVolumesDefined = false;

    private static bool $conditionsDefined = false;

    private static bool $exposeShortcutsDefined = false;

    private static string $defaultsDefined = '';

    private static string $versionLevel = '1.30';

    private static ?string $clusterGitVersion = null;

    private ?string $calledUrl = null;

    private ?string $clusterName = null;

    private ?Cluster $cluster = null;

    private string $clusterType = 'behat';

    private ?string $envName = null;

    private ?Environment $environment = null;

    private ?string $repositoryUrl = null;

    private ?GitRepository $sourceRepository = null;

    private ?string $historyMessage = null;

    private ?string $historyDate = null;

    private ?Response $response = null;

    private ?string $requestBody = null;

    private static bool $useHnc = false;

    private static string $hncSuffix = '';

    private array $manifests = [];

    /**
     * @var array<string, string> captured Docker Compose artifacts (compose.yaml + playbooks) keyed by file name
     */
    private array $composeArtifacts = [];

    /**
     * @var array<string, string> captured Traefik dynamic-configuration artifacts keyed by file name
     */
    private array $traefikArtifacts = [];

    /**
     * @var array<string, string> captured config/secret files referenced by the Compose Specification,
     *      keyed by their forward-slash relative path ("configs/<name>", "secrets/<name>")
     */
    private array $referencedFiles = [];

    /**
     * @var array<int, array{command: array<int, string>, timeout: ?float}> every `ansible-playbook` command
     *      line built by the real SymfonyProcessRunner, captured by the mocked Process factory
     */
    private array $ansibleRuns = [];

    /**
     * @var array<string, string> rendered inventory.ini keyed by stage ("deploy", "expose")
     */
    private array $ansibleInventories = [];

    /**
     * @var array<string, string> content of the SSH private key materialized by the real RunnerFactory, keyed by
     *      stage ("deploy", "expose"), read back while the playbook runs: the runner removes it as soon as the run
     *      is over
     */
    private array $ansibleKeyFileContents = [];

    /**
     * In-memory workspace filesystem of the real DockerCompose Driver, kept to assert that nothing sensitive
     * (SSH private key, per-run working directories) survives the runs
     */
    private ?Filesystem $composeWorkspaceFilesystem = null;

    public bool $slowDb = false;

    public bool $slowBuilder = false;

    private ?string $paasFile = null;

    public array $additionalsParameters = [
        'teknoo.east.paas.default_storage_provider' => 'default',
    ];

    public ?string $jobJsonExported = null;

    private array $nextJobDefault = [];

    private ?string $testStorageIdentifier = null;

    private ?string $testStorageSize = null;

    private ?string $testDefaultOciRegistryConfig = null;

    private string $privateKey = __DIR__ . '/../var/keys/private.pem';

    private string $publicKey = __DIR__ . '/../var/keys/public.pem';

    public static array $messageByTypeIsEncrypted = [];

    private static bool $CDCompared = false;

    public readonly int $loopCountToWait;

    public function __construct(
        int $timeoutSeconds,
    ) {
        include_once __DIR__ . '/../../tests/fakeQuery.php';

        //Calibrates the number needed to simulate operations that are too long using str_repeat. Depending on the
        // machines, str_repeat can take more or less time and tests may fail.
        $t0 = microtime(true);
        for ($i = 0; $i < 100; $i++) {
            $x = str_repeat('x', self::STR_REPEAT_FOR_SIMULATION);
        }
        $t1 = microtime(true);
        $duration = ($t1 - $t0) / 100;

        if (0.0 === $duration) {
            $duration = 1;
        }

        $timeoutMicroSecond = $timeoutSeconds * 1000000;
        $this->loopCountToWait = (int) (ceil($timeoutMicroSecond / $duration));
    }

    /**
     * @throws Exception
     */
    #[Given('the platform is booted')]
    public function thePlatformIsBooted(): void
    {
        if (!empty($this->testStorageIdentifier)) {
            $this->additionalsParameters['teknoo.east.paas.default_storage_provider'] = $this->testStorageIdentifier;
        }

        if (!empty($this->testStorageSize)) {
            $this->additionalsParameters['teknoo.east.paas.default_storage_size'] = $this->testStorageSize;
        }

        if (!empty($this->testDefaultOciRegistryConfig)) {
            $this->additionalsParameters['teknoo.east.paas.default_oci_registry_config_name'] =
                $this->testDefaultOciRegistryConfig;
        }

        $this->initiateSymfonyKernel();

        $this->sfContainer->set(ObjectManager::class, $this->buildObjectManager());
        $this->sfContainer->get(DatesService::class)
            ->setCurrentDate(new DateTime('2018-10-01 02:03:04', new DateTimeZone('UTC')));

        $counter = 0;
        $this->sfContainer
            ->get(SerialGenerator::class)
            ->setGenerator(function () use (&$counter): int {
                return ++$counter;
            });
    }

    private function initiateSymfonyKernel(): void
    {
        $this->kernel = new class ($this, 'test') extends BaseKernel {
            use MicroKernelTrait;

            private FeatureContext $context;

            public function __construct(FeatureContext $context, string $environment)
            {
                $this->context = $context;

                parent::__construct($environment, false);
            }

            public function getProjectDir(): string
            {
                return dirname(__DIR__, 2);
            }

            public function getCacheDir(): string
            {
                return dirname(__DIR__) . '/var/cache';
            }

            public function getLogDir(): string
            {
                return dirname(__DIR__) . '/var/logs';
            }

            public function registerBundles(): iterable
            {
                yield new FrameworkBundle();
                yield new EastFoundationBundle();
                yield new TeknooEastCommonBundle();
                yield new TeknooEastPaasBundle();
                yield new DIBridgeBundle();
                yield new SecurityBundle();
            }

            protected function configureContainer(SfContainerBuilder $container, LoaderInterface $loader): void
            {
                $confDir = __DIR__ . '/config';
                $configExts = '.{php,xml,yaml,yml}';
                $loader->load($confDir . '/{packages}/*' . $configExts, 'glob');
                $loader->load($confDir . '/{services}' . $configExts, 'glob');
                $loader->load(__DIR__ . '/config/services.yaml');
                $container->setParameter('container.autowiring.strict_mode', true);
                $container->setParameter('container.dumper.inline_class_loader', true);

                foreach ($this->context->additionalsParameters as $name => &$params) {
                    if (!$params instanceof Closure) {
                        $container->setParameter($name, $params);
                    }
                }

                unset($params);

                $container->set(ObjectManager::class, $this->context->buildObjectManager());
            }

            protected function configureRoutes($routes): void
            {
                if ($routes instanceof RoutingConfigurator) {
                    $routes->import(__DIR__ . '/config/routes/*.yaml', 'glob');
                } else {
                    $routes->import(__DIR__ . '/config/routes/*.yaml', '', 'glob');
                }
            }

            protected function getContainerClass(): string
            {
                $characters = 'abcdefghijklmnopqrstuvwxyz';
                $str = '';
                for ($i = 0; $i < 10; ++$i) {
                    $str .= $characters[random_int(0, strlen($characters) - 1)];
                }

                return $str;
            }
        };

        $this->kernel->boot();
        $this->sfContainer = $this->kernel->getContainer();

        $diContainer = $this->sfContainer->get(DiContainer::class);
        foreach ($this->additionalsParameters as $name => &$params) {
            if ($params instanceof Closure) {
                $diContainer->set(
                    $name, fn () => $params,
                );
            }
        }
    }

    #[BeforeScenario]
    public function clearData(): void
    {
        $this->objectManager = null;
        $this->repositories = [];
        self::$objects = [];
        $this->accountId = null;
        $this->account = null;
        self::$projectName = null;
        $this->projectId = null;
        $this->project = null;
        $this->calledUrl = null;
        $this->clusterName = null;
        $this->envName = null;
        $this->repositoryUrl = null;
        $this->response = null;
        $this->slowDb = false;
        $this->slowBuilder = false;
        $this->paasFile = null;
        $this->jobJsonExported = null;
        $this->testStorageIdentifier = null;
        $this->testStorageSize = null;
        $this->testDefaultOciRegistryConfig = null;
        $this->quotasAllowed = [];
        $this->nextJobDefault = [];
        $this->additionalsParameters = [
            'teknoo.east.paas.default_storage_provider' => 'default',
        ];
        self::$quotasDefined = '';
        self::$ingressProvider = '';
        self::$defaultsDefined = '';
        self::$versionLevel = '1.30';
        self::$clusterGitVersion = null;
        self::$jobsDefined = false;
        self::$sharedVolumesDefined = false;
        self::$conditionsDefined = false;
        self::$exposeShortcutsDefined = false;
        self::$CDCompared = false;

        if (!empty($_ENV['TEKNOO_PAAS_SECURITY_ALGORITHM'])) {
            unset($_ENV['TEKNOO_PAAS_SECURITY_ALGORITHM']);
        }

        if (!empty($_ENV['TEKNOO_PAAS_SECURITY_PRIVATE_KEY'])) {
            unset($_ENV['TEKNOO_PAAS_SECURITY_PRIVATE_KEY']);
        }

        if (!empty($_ENV['TEKNOO_PAAS_SECURITY_PRIVATE_KEY_PASSPHRASE'])) {
            unset($_ENV['TEKNOO_PAAS_SECURITY_PRIVATE_KEY_PASSPHRASE']);
        }

        if (!empty($_ENV['TEKNOO_PAAS_SECURITY_PUBLIC_KEY'])) {
            unset($_ENV['TEKNOO_PAAS_SECURITY_PUBLIC_KEY']);
        }

        self::$messageByTypeIsEncrypted = [];
    }

    public function getRepository(string $className): DocumentRepository
    {
        if (!isset($this->repositories[$className])) {
            throw new RuntimeException("Missing $className");
        }

        return $this->repositories[$className];
    }

    public function getObject(string $className, string $id): ?ObjectInterface
    {
        return self::$objects[$className][$id] ?? null;
    }

    public function setObject(string $className, string $id, $object): void
    {
        self::$objects[$className][$id] = $object;
    }

    public function buildObjectManager(): ObjectManager
    {
        $this->objectManager = new class ($this->getRepository(...), $this) implements ObjectManager {
            private $repositories;

            public function __construct(
                callable $repositories,
                private readonly FeatureContext $context,
            ) {
                $this->repositories = $repositories;
            }

            public function find(string $className, mixed $id): object|null
            {
            }

            public function persist($object): void
            {
                if ($this->context->slowDb) {
                    for ($i = 0; $i <= $this->context->loopCountToWait; ++$i) {
                        $x = str_repeat('x', $this->context::STR_REPEAT_FOR_SIMULATION);
                    }
                }
            }

            public function remove($object): void
            {
            }

            public function merge($object): void
            {
            }

            public function clear($objectName = null): void
            {
            }

            public function detach($object): void
            {
            }

            public function refresh($object): void
            {
            }

            public function flush(): void
            {
            }

            public function getRepository($className): DocumentRepository
            {
                return ($this->repositories)($className);
            }

            public function getClassMetadata(string $className): ClassMetadata
            {
            }

            public function getMetadataFactory(): ClassMetadataFactory
            {
            }

            public function initializeObject($obj): void
            {
            }

            public function contains($object): bool
            {
                return true;
            }

            public function isUninitializedObject(mixed $value): bool
            {
                return false;
            }
        };

        return $this->objectManager;
    }

    private function buildRepository(string $className): void
    {
        $this->repositories[$className] = new class ($className, $this->getObject(...), $this->setObject(...)) extends DocumentRepository {
            private readonly string $className;

            /** @var callable */
            private $getter;

            /** @var callable */
            private $setter;

            public function __construct(string $className, callable $getter, callable $setter)
            {
                $this->className = $className;
                $this->getter = $getter;
                $this->setter = $setter;
            }

            public function register(string $id, $object): self
            {
                ($this->setter)($this->className, $id, $object);

                return $this;
            }

            public function findOneBy(array $criteria, ?array $sort = null): ?object
            {
                $id = $criteria['id'];
                return ($this->getter)($this->className, $id);
            }

            public function getClassName(): string
            {
                return $this->className;
            }

            public function createQueryBuilder(): QueryBuilder
            {
                return new class ($this->getter, $this->className) extends QueryBuilder {
                    private array $criteria;

                    /**
                     * @var callable
                     */
                    private $getter;

                    public function __construct(
                        callable $getter,
                        private readonly string $className,
                    ) {
                        $this->getter = $getter;
                    }

                    public function equals($value): QueryBuilder
                    {
                        $this->criteria = $value;

                        return $this;
                    }

                    public function prime($primer = true): QueryBuilder
                    {
                        return $this;
                    }

                    public function getQuery(array $options = []): Query
                    {
                        $query = new Query();

                        $id = $this->criteria['id'] ?? $this->criteria['_id'];
                        $query->resultToReturn = ($this->getter)($this->className, $id);


                        return $query;
                    }
                };
            }
        };
    }

    #[Given('I have a configured platform')]
    public function iHaveAConfiguredPlatform(): void
    {
        $this->clusterType = 'behat';
        $this->composeArtifacts = [];
        $this->traefikArtifacts = [];
        $this->ansibleRuns = [];
        $this->ansibleInventories = [];
        $this->ansibleKeyFileContents = [];
        $this->composeWorkspaceFilesystem = null;

        $this->buildRepository(Account::class);
        $this->buildRepository(Cluster::class);
        $this->buildRepository(Job::class);
        $this->buildRepository(Project::class);
        $this->buildRepository(User::class);

        self::$useHnc = false;
        $this->additionalsParameters = [
            'teknoo.east.paas.default_storage_provider' => 'default',
        ];
    }

    #[Given('some defaults to compile jobs')]
    public function someDefaultsToCompileJobs(): void
    {
        $this->testStorageIdentifier = 'system-defaults-storage-identifiers';
        $this->testStorageSize = '987Gi';
        $this->testDefaultOciRegistryConfig = 'system-oci-registry-behat';
        self::$defaultsDefined = 'system';
    }

    #[Given('encryption capacities between servers and agents')]
    public function encryptionCapacitiesBetweenServersAndAgents(): void
    {
        if (!file_exists($this->privateKey) || !is_readable($this->privateKey)) {
            $pk = RSA::createKey(1024);

            file_put_contents($this->privateKey, $pk->toString('PKCS8'));
            file_put_contents($this->publicKey, $pk->getPublicKey()->toString('PKCS8'));
        }

        $_ENV['TEKNOO_PAAS_SECURITY_ALGORITHM'] = Algorithm::RSA->value;
        $_ENV['TEKNOO_PAAS_SECURITY_PRIVATE_KEY'] = $this->privateKey;
        $_ENV['TEKNOO_PAAS_SECURITY_PUBLIC_KEY'] = $this->publicKey;
    }

    #[Then('all messages must be not encrypted')]
    public function allMessagesMustBeNotEncrypted(): void
    {
        $this->checkMessagesAreEncryptedOrNot(false);
    }

    #[Then('all messages must be encrypted')]
    public function allMessagesMustBeEncrypted(): void
    {
        $this->checkMessagesAreEncryptedOrNot(true);
    }

    private function checkMessagesAreEncryptedOrNot(bool $encryptionEnable): void
    {
        $expectedStatus = 'decrypted';
        if ($encryptionEnable) {
            $expectedStatus = 'encrypted';
        }

        Assert::assertNotEmpty(self::$messageByTypeIsEncrypted);

        foreach (self::$messageByTypeIsEncrypted as $class => $value) {
            Assert::assertEquals(
                $encryptionEnable,
                $value,
                "Messages of {$class} are not {$expectedStatus}",
            );
        }
    }

    #[Given('A consumer Account :id')]
    public function aConsumerAccount(?string $id): void
    {
        $this->accountId = $id;
        $this->repositories[Account::class]->register(
            $id,
            $this->account = new Account()
                ->setId($this->accountId)
                ->setName('Consumer Account')
                ->setNamespace('behat-test')
        );
    }

    #[Given('quotas defined for this account')]
    public function quotasDefinedForThisAccount(): void
    {
        $this->account?->setQuotas(
            $this->quotasAllowed = [
                new AccountQuota('compute', 'cpu', '10'),
                new AccountQuota('memory', 'memory', '1 Gi'),
            ]
        );
    }

    #[Given('larges quotas defined for this account')]
    public function largesQuotasDefinedForThisAccount(): void
    {
        $this->account?->setQuotas(
            $this->quotasAllowed = [
                new AccountQuota('compute', 'cpu', '5'),
                new AccountQuota('memory', 'memory', '1 Gi'),
            ]
        );
    }

    #[Given('a project on this account :name with the id :id')]
    #[Given('a project on this account :name with the id :id and a prefix :prefix')]
    public function aProjectOnThisAccountWithTheId(?string $name, ?string $id, string $prefix = ''): void
    {
        self::$projectName = $name;
        $this->projectId = $id;
        self::$projectPrefix = $prefix;

        $this->repositories[Project::class]->register(
            $id,
            $this->project = new Project($this->account)->setId($this->projectId)->setName(self::$projectName)
        );

        if (self::$useHnc) {
            self::$hncSuffix = '-' . str_replace(' ', '', strtolower((string) $name));
        } else {
            self::$hncSuffix = '';
        }
    }

    /**
     * SSH address of the docker-compose cluster, in the "ssh://user@host:port" form the Driver parses to
     * build the Ansible inventory and the RunnerFactory parses to fall back on an SSH user.
     */
    private function composeClusterAddress(): string
    {
        return 'ssh://' . self::COMPOSE_SSH_USER . '@' . self::COMPOSE_SSH_HOST . ':22';
    }

    #[Given('a cluster :name dedicated to the environment :id')]
    public function aClusterDedicatedToTheEnvironment(?string $name, ?string $id): void
    {
        $this->clusterName = $name;
        $this->envName = $id;

        //The Docker Compose driver connects over SSH: use an "ssh://user@host:port" address and map the
        //ClusterCredentials to SSH (clientKey = private key, username/password = SSH login).
        $isDockerCompose = 'docker-compose' === $this->clusterType;
        if ($isDockerCompose) {
            $address = $this->composeClusterAddress();
        } else {
            $address = 'https://foo-bar';
        }

        if ($isDockerCompose) {
            $credentials = new ClusterCredentials(
                clientKey: self::COMPOSE_SSH_PRIVATE_KEY,
                username: self::COMPOSE_SSH_USER,
                password: 'behatBecomePassword',
            )->setId('cluster-auth-id');
        } else {
            $credentials = new ClusterCredentials(
                caCertificate: 'caCertValue',
                clientCertificate: 'fooBar',
                clientKey: 'barKey',
                token: 'fooBar',
            )->setId('cluster-auth-id');
        }

        $this->project->setClusters([
            $this->cluster = new Cluster()
                ->setId('cluster-id')
                ->setType($this->clusterType)
                ->setProject($this->project)
                ->setName($this->clusterName)
                ->setNamespace('behat-test')
                ->useHierarchicalNamespaces(self::$useHnc)
                ->setEnvironment($this->environment = new Environment($this->envName))
                ->setAddress($address)
                ->setIdentity($credentials)
        ]);
    }

    #[Given('a repository on the url :url')]
    public function aRepositoryOnTheUrl(?string $url): void
    {
        $this->repositoryUrl = $url;

        $this->project->setSourceRepository(
            $this->sourceRepository = new GitRepository($this->repositoryUrl)->setId('git-id')
        );
    }

    #[Given('a oci repository')]
    public function aOciRepository(): void
    {
        $this->project->setImagesRegistry(
            new ImageRegistry(
                apiUrl: 'https://foo.bar',
                identity:
                new XRegistryAuth(
                    username: 'fooBar',
                    password: 'fooBar',
                    email: 'fooBar',
                    auth: '',
                    serverAddress: 'fooBar',
                )->setId('xauth-id'),
            )
        );
    }

    /**
     * @throws Exception
     */
    #[When('I call the PaaS with this PUT request :url')]
    public function iCallThePaasWithThisPutRequest(string $url): void
    {
        $this->calledUrl = $url;

        $request = Request::create(
            'https://' . $this->sfContainer->getParameter('api_hostname') . $this->calledUrl,
            'PUT',
            [],
            [],
            [],
            [],
            $this->requestBody
        );
        $this->response = $this->kernel->handle($request);
    }

    /**
     * @throws Exception
     */
    #[When('I call the PaaS with this PUT request :url with body :body and content type defined to :contentType')]
    public function iCallThePaasWithThisPutRequestWithBodyAndContentTypeDefinedTo(
        string $url,
        string $body,
        string $contentType,
    ): void {
        $this->calledUrl = $url;
        $this->requestBody = $body;

        $request = Request::create(
            uri: 'https://' . $this->sfContainer->getParameter('api_hostname') . $this->calledUrl,
            method: 'PUT',
            server: ['CONTENT_TYPE' => $contentType],
            content: $this->requestBody,
        );

        $this->response = $this->kernel->handle($request);
    }

    /**
     * @throws JsonException
     * @throws Exception
     */
    #[When('I push a new message :text at :date to :url')]
    public function iPushANewMessageAtTo(string $text, string $date, string $url): void
    {
        $this->calledUrl = $url;

        $body = json_encode(
            new History(
                null,
                $this->historyMessage = $text,
                new DateTime($this->historyDate = $date)
            ),
            JSON_THROW_ON_ERROR,
        );

        $request = Request::create(
            uri: 'https://' . $this->sfContainer->getParameter('api_hostname') . $this->calledUrl,
            method: 'PUT',
            content: $body,
        );

        $this->response = $this->kernel->handle($request);
    }

    /**
     * @throws JsonException
     * @throws Exception
     */
    #[When('I run a job :jobId from project :projectId to :url')]
    public function iRunANewJobFromProjectAtTo(string $jobId, string $projectId, ?string $url): void
    {
        $defaults = match (self::$defaultsDefined) {
            'system', 'generic', 'cluster' => [],
            'job-generic', 'job-cluster' => $this->nextJobDefault,
            default => ['storage-provider' => 'nfs'],
        };

        $this->calledUrl = $url;
        $body = json_encode(
            value: $this->getNormalizedJob(
                variables: [
                    'FOO' => 'foo',
                    'ENV' => 'prod',
                    'PHP_VERSION' => 7.4
                ],
                hnc: self::$useHnc,
                jobId: 'jobid',
                extra: [
                    'foo' => 'bar',
                ],
                defaults: $defaults,
                quotas: $this->quotasAllowed,
            ),
            flags: JSON_THROW_ON_ERROR,
        );

        $request = Request::create(
            uri: 'https://' . $this->sfContainer->getParameter('api_hostname') . $this->calledUrl,
            method: 'PUT',
            content: $body,
        );

        $this->response = $this->kernel->handle($request);
    }

    #[Then('I must obtain an HTTP answer with this status code equals to :code')]
    public function iMustObtainAnHttpAnswerWithThisStatusCodeEqualsTo(string $code): void
    {
        Assert::assertInstanceOf(Response::class, $this->response);
        Assert::assertEquals($code, $this->response->getStatusCode(), $this->response->getContent());
    }

    /**
     * @throws JsonException
     */
    #[Then('with this body answer, the problem json, :body')]
    public function withThisBodyAnswerTheProblemJson($body): void
    {
        $body = match ($body) {
            'if{ENV=prod} error' => <<<EOF
{"type":"https:\/\/teknoo.software\/probs\/issue","title":"DOMDocument::schemaValidateSource(): Element '{http:\/\/xml.teknoo.software\/schemas\/east\/paas-validation}node', attribute 'name': 'if{ENV=prod}' is not a valid value of the atomic type '{http:\/\/xml.teknoo.software\/schemas\/east\/paas-validation}paas_token'.","status":400,"detail":["DOMDocument::schemaValidateSource(): Element '{http:\/\/xml.teknoo.software\/schemas\/east\/paas-validation}node', attribute 'name': 'if{ENV=prod}' is not a valid value of the atomic type '{http:\/\/xml.teknoo.software\/schemas\/east\/paas-validation}paas_token'."]}
EOF,
            'expose shortcuts validation error' => <<<EOF
{"type":"https:\/\/teknoo.software\/probs\/issue","title":"DOMDocument::schemaValidateSource(): Element '{http:\/\/xml.teknoo.software\/schemas\/east\/paas-validation}services': This element is not expected.","status":400,"detail":["DOMDocument::schemaValidateSource(): Element '{http:\/\/xml.teknoo.software\/schemas\/east\/paas-validation}services': This element is not expected."]}
EOF,
            'duplicated service error' => <<<EOF
{"type":"https:\/\/teknoo.software\/probs\/issue","title":"teknoo.east.paas.error.recipe.configuration.compilation_error","status":400,"detail":["teknoo.east.paas.error.recipe.configuration.compilation_error","Service demo-nginx is already defined in the deployment"]}
EOF,
            'duplicated ingress error' => <<<EOF
{"type":"https:\/\/teknoo.software\/probs\/issue","title":"teknoo.east.paas.error.recipe.configuration.compilation_error","status":400,"detail":["teknoo.east.paas.error.recipe.configuration.compilation_error","Ingress demo-nginx is already defined in the deployment"]}
EOF,
            'job success code error' => <<<EOF
{"type":"https:\/\/teknoo.software\/probs\/issue","title":"Kubernetes accepts only the exit code 0 in `success-on`, job job-translation","status":400,"detail":["Kubernetes accepts only the exit code 0 in `success-on`, job job-translation"]}
EOF,
            'job validation error' => <<<EOF
{"type":"https:\/\/teknoo.software\/probs\/issue","title":"DOMDocument::schemaValidateSource(): Element '{http:\/\/xml.teknoo.software\/schemas\/east\/paas-validation}jobs': This element is not expected.","status":400,"detail":["DOMDocument::schemaValidateSource(): Element '{http:\/\/xml.teknoo.software\/schemas\/east\/paas-validation}jobs': This element is not expected."]}
EOF,
            default => $body,
        };

        Assert::assertEquals('application/problem+json', $this->response->headers->get('Content-Type'));
        $expected = json_decode((string) $body, true, 512, JSON_THROW_ON_ERROR);
        $actual = json_decode($this->response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        Assert::assertEquals($expected, $actual);
    }

    private function getNormalizedJob(
        array $variables = [],
        bool $hnc = false,
        string $jobId = '',
        array $extra = [],
        array $defaults = [],
        array $quotas = [],
    ): array {
        $isDockerCompose = 'docker-compose' === $this->clusterType;

        if ($isDockerCompose) {
            return [
                '@class' => OriJob::class,
                'id' => $jobId,
                'project' => [
                    '@class' => OriProject::class,
                    'id' => $this->projectId,
                    'name' => self::$projectName,
                ],
                'prefix' => self::$projectPrefix,
                'environment' => [
                    '@class' => Environment::class,
                    'name' => $this->envName,
                ],
                'source_repository' => [
                    '@class' => GitRepository::class,
                    'id' => 'git-id',
                    'pull_url' => $this->repositoryUrl,
                    'default_branch' => 'main',
                    'identity' => null,
                ],
                'images_repository' => [
                    '@class' => ImageRegistry::class,
                    'id' => '',
                    'api_url' => 'https://foo.bar',
                    'identity' => [
                        '@class' => XRegistryAuth::class,
                        'id' => 'xauth-id',
                        'username' => 'fooBar',
                        'password' => 'fooBar',
                        'email' => 'fooBar',
                        'auth' => '',
                        'server_address' => 'fooBar',
                    ],
                ],
                'clusters' => [
                    [
                        '@class' => Cluster::class,
                        'id' => 'cluster-id',
                        'name' => $this->clusterName,
                        'type' => $this->clusterType,
                        //The Docker Compose driver connects over SSH, so the serialized job must carry the same
                        //"ssh://user@host:port" address and SSH-shaped credentials as the Cluster object built by
                        //aClusterDedicatedToTheEnvironment(); this is the copy the worker actually deploys with.
                        'address' => $this->composeClusterAddress(),
                        'identity' => [
                            '@class' => ClusterCredentials::class,
                            'id' => 'cluster-auth-id',
                            'ca_certificate' => '',
                            'client_certificate' => '',
                            'client_key' => self::COMPOSE_SSH_PRIVATE_KEY,
                            'token' => '',
                            'username' => self::COMPOSE_SSH_USER,
                            'password' => 'behatBecomePassword',
                        ],
                        'environment' => [
                            '@class' => Environment::class,
                            'name' => $this->envName,
                        ],
                        'locked' => false,
                        'namespace' => 'behat-test',
                        'use_hierarchical_namespaces' => $hnc,
                    ],
                ],
                'history' => [
                    'message' => 'teknoo.east.paas.jobs.configured',
                    'date' => '2018-10-01 02:03:04 UTC',
                    'is_final' => false,
                    'extra' => [],
                    'previous' => null,
                    'serial_number' => 0,
                ],
                'extra' => $extra,
                'defaults' => $defaults,
                'quotas' => $quotas,
                'variables' => $variables,
            ];
        } else {
            return [
                '@class' => OriJob::class,
                'id' => $jobId,
                'project' => [
                    '@class' => OriProject::class,
                    'id' => $this->projectId,
                    'name' => self::$projectName,
                ],
                'prefix' => self::$projectPrefix,
                'environment' => [
                    '@class' => Environment::class,
                    'name' => $this->envName,
                ],
                'source_repository' => [
                    '@class' => GitRepository::class,
                    'id' => 'git-id',
                    'pull_url' => $this->repositoryUrl,
                    'default_branch' => 'main',
                    'identity' => null,
                ],
                'images_repository' => [
                    '@class' => ImageRegistry::class,
                    'id' => '',
                    'api_url' => 'https://foo.bar',
                    'identity' => [
                        '@class' => XRegistryAuth::class,
                        'id' => 'xauth-id',
                        'username' => 'fooBar',
                        'password' => 'fooBar',
                        'email' => 'fooBar',
                        'auth' => '',
                        'server_address' => 'fooBar',
                    ],
                ],
                'clusters' => [
                    [
                        '@class' => Cluster::class,
                        'id' => 'cluster-id',
                        'name' => $this->clusterName,
                        'type' => $this->clusterType,
                        //The Docker Compose driver connects over SSH, so the serialized job must carry the same
                        //"ssh://user@host:port" address and SSH-shaped credentials as the Cluster object built by
                        //aClusterDedicatedToTheEnvironment(); this is the copy the worker actually deploys with.
                        'address' => 'https://foo-bar',
                        'identity' => [
                            '@class' => ClusterCredentials::class,
                            'id' => 'cluster-auth-id',
                            'ca_certificate' => 'caCertValue',
                            'client_certificate' => 'fooBar',
                            'client_key' => 'barKey',
                            'token' => 'fooBar',
                            'username' => '',
                            'password' => '',
                        ],
                        'environment' => [
                            '@class' => Environment::class,
                            'name' => $this->envName,
                        ],
                        'locked' => false,
                        'namespace' => 'behat-test',
                        'use_hierarchical_namespaces' => $hnc,
                    ],
                ],
                'history' => [
                    'message' => 'teknoo.east.paas.jobs.configured',
                    'date' => '2018-10-01 02:03:04 UTC',
                    'is_final' => false,
                    'extra' => [],
                    'previous' => null,
                    'serial_number' => 0,
                ],
                'extra' => $extra,
                'defaults' => $defaults,
                'quotas' => $quotas,
                'variables' => $variables,
            ];
        }
    }

    #[Then('with the job normalized in the body')]
    public function withTheJobNormalizedInTheBody(): void
    {
        $job = $this->getNormalizedJob([]);

        $content = json_decode($this->response->getContent(), true);
        try {
            Assert::assertEquals(
                $job,
                $content
            );
        } catch (ExpectationFailedException $error) {
            throw new RuntimeException((string)$error, $error->getCode(), $error);
        }
    }

    /**
     * @throws JsonException
     */
    #[Then('with the job normalized in the body with variables :variables')]
    #[Then('with the job normalized in the body with variables :variables and quotas :quota')]
    public function withTheJobNormalizedInTheBodyWithVariables($variables, string $quota = ''): void
    {
        $job = $this->getNormalizedJob(
            variables: json_decode((string) $variables, true, 512, JSON_THROW_ON_ERROR),
            quotas: match ($quota) {
                'defined' => $this->quotasAllowed,
                default => [],
            },
        );

        $content = json_decode($this->response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        try {
            Assert::assertEquals(json_decode(json_encode($job), true), $content);
        } catch (ExpectationFailedException $error) {
            throw new RuntimeException((string)$error, $error->getCode(), $error);
        }
    }

    /**
     * @throws JsonException
     */
    #[Then('with the job normalized with hnc in the body')]
    public function withTheJobNormalizedWithHncInTheBody(): void
    {
        $job = $this->getNormalizedJob([], true);

        $content = json_decode($this->response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        try {
            Assert::assertEquals(
                $job,
                $content
            );
        } catch (ExpectationFailedException $error) {
            throw new RuntimeException((string)$error, $error->getCode(), $error);
        }
    }

    /**
     * @throws JsonException
     */
    #[Then('with the job normalized with hnc in the body with variables :variables and quotas defined')]
    public function withTheJobNormalizedWithHncInTheBodyWithVariables($variables): void
    {
        $job = $this->getNormalizedJob(
            variables: json_decode((string) $variables, true),
            hnc: true,
            quotas: $this->quotasAllowed
        );

        $content = json_decode($this->response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        try {
            Assert::assertEquals(json_decode(json_encode($job), true), $content);
        } catch (ExpectationFailedException $error) {
            throw new RuntimeException((string)$error, $error->getCode(), $error);
        }
    }

    #[Given('the next job will have generic defaults set in job unit')]
    public function theNextJobWillHaveGenericDefaultsSetInJobUnit(): void
    {
        if (self::$defaultsDefined !== '' && self::$defaultsDefined !== '0') {
            self::$defaultsDefined = 'job-generic';
        }

        $this->nextJobDefault = [
            'storage-provider' => 'job-default-behat-provider',
            'storage-size' => '45Gi',
            'oci-registry-config-name' => 'oci-registry-behat-job',
        ];
    }

    #[Given("the next job will have cluster's defaults set in job unit")]
    public function theNextJobWillHaveClusterDefaultsSetInJobUnit(): void
    {
        if (empty(self::$defaultsDefined)) {
            self::$defaultsDefined = 'job-cluster';
        }

        $this->nextJobDefault = [
            'storage-provider' => 'job-default-behat-provider',
            'storage-size' => '45Gi',
            'oci-registry-config-name' => 'oci-registry-behat-job',
            'clusters' => [
                'behat-cluster' => [
                    'storage-provider' => 'job-cluster-default-behat-provider',
                ]
            ]
        ];
    }

    /**
     * @throws Exception
     */
    private function setAJobWithTheIdAtDate(
        mixed $id,
        string $date,
        ?int $countVCore = null,
        ?string $countMemory = null
    ): void {
        $this->jobDate = $date;

        $job = new Job()->setId($id)
            ->setProject($this->project)
            ->setSourceRepository($this->sourceRepository)
            ->setClusters([$this->cluster])
            ->setEnvironment($this->environment)
            ->setExtra(['foo' => 'bar'])
            ->setDefaults(['storage-provider' => 'nfs'])
            ->addToHistory('teknoo.east.paas.jobs.configured', new DateTime($this->jobDate))
            ->setDefaults($this->nextJobDefault);

        $quotas = $this->quotasAllowed;
        if ($countVCore) {
            $quotas[] = new AccountQuota(
                category: 'compute',
                type: 'cpu',
                capacity: (string)$countVCore,
                requires: (string)round($countVCore * 0.75, 1)
            );
        }

        if ($countMemory) {
            $quotas[] = new AccountQuota(category: 'memory', type: 'memory', capacity: $countMemory);
        }

        if (!empty($quotas)) {
            $job->setQuotas($this->quotasAllowed = $quotas);
        }

        $this->repositories[Job::class]->register(
            $id,
            $job
        );
    }

    /**
     * @throws Exception
     */
    #[Given('a job with the id :id at date :date')]
    #[Given('a job with the id :id at date :date and with :countVCore vcore and :countMemory memory quotas')]
    public function aJobWithTheIdAtDate(
        mixed $id,
        string $date,
        ?int $countVCore = null,
        ?string $countMemory = null
    ): void {
        $this->setAJobWithTheIdAtDate($id, $date, $countVCore, $countMemory);
    }

    /**
     * @throws JsonException
     * @throws Exception
     */
    #[Then('with the history :message at date :date normalized in the body')]
    public function withTheHistoryAtDateNormalizedInTheBody(?string $message, ?string $date): void
    {
        $history = [
            'message' => $this->historyMessage = $message,
            'date' => $this->historyDate = $date,
            'is_final' => false,
            'extra' => [],
            'previous' => new History(
                null,
                'teknoo.east.paas.jobs.configured',
                new DateTime($this->jobDate)
            ),
            'serial_number' => 0,
        ];
        Assert::assertEquals(
            json_encode($history, JSON_THROW_ON_ERROR),
            $this->response->getContent()
        );
    }

    /**
     * @throws JsonException
     */
    #[Then('with the final history at date :date in the body')]
    #[Then('with the final history at date :date and with the serial at :serial in the body')]
    public function withTheFinalHistoryInTheBody(string $date, int $serial = 1): void
    {
        $history = [
            'message' => DispatchResultInterface::class,
            'date' => $this->historyDate = $date,
            'is_final' => true,
            'extra' => [
                'foo' => 'bar',
                'result' => [],
            ],
            'previous' => null,
            'serial_number' => $serial,
        ];

        $content = json_decode($this->response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        Assert::assertEquals($history, $content);

        Assert::assertTrue(self::$CDCompared, 'CD Is not compared');
    }

    #[Given('a malformed body')]
    public function aMalformedBody(): void
    {
        $this->requestBody = 'fooBar';
    }

    #[Given('a project with a complete paas file')]
    public function aProjectWithACompletePaasFile(): void
    {
        $this->paasFile = __DIR__ . '/paas.yaml';
        self::$quotasDefined = '';
    }

    #[Given('a project with a paas file using Traefik backend')]
    public function aProjectWithAPaasFileUsingTraefikBackend(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-traefik-backend.yaml';
        self::$ingressProvider = 'traefik';
    }

    #[Given('a project with a complete paas file with conditions')]
    public function aProjectWithACompletePaasFileWithConditions(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-conditions.yaml';
        self::$conditionsDefined = true;
        self::$quotasDefined = '';
    }

    #[Given('a project with a complete paas file with conditions with wrong version')]
    public function aProjectWithACompletePaasFileWithConditionsWithWrongVersion(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-conditions-and-wrong-version.yaml';
        self::$conditionsDefined = true;
        self::$quotasDefined = '';
    }

    #[Given('a project with a paas file using expose shortcuts')]
    public function aProjectWithAPaasFileUsingExposeShortcuts(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-expose-shortcuts.yaml';
        self::$exposeShortcutsDefined = true;
        self::$quotasDefined = '';
    }

    #[Given('a project with a paas file using expose shortcuts with wrong version')]
    public function aProjectWithAPaasFileUsingExposeShortcutsWithWrongVersion(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-expose-shortcuts-and-wrong-version.yaml';
        self::$exposeShortcutsDefined = true;
        self::$quotasDefined = '';
    }

    #[Given('a project with a paas file using expose shortcuts and a duplicated service')]
    public function aProjectWithAPaasFileUsingExposeShortcutsAndADuplicatedService(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-duplicated-service.yaml';
        self::$exposeShortcutsDefined = true;
        self::$quotasDefined = '';
    }

    #[Given('a project with a paas file using expose shortcuts and a duplicated ingress')]
    public function aProjectWithAPaasFileUsingExposeShortcutsAndADuplicatedIngress(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-duplicated-ingress.yaml';
        self::$exposeShortcutsDefined = true;
        self::$quotasDefined = '';
    }

    #[Given('a project with a complete paas file with jobs')]
    public function aProjectWithACompletePaasFileWithJobs(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-jobs.yaml';
        self::$jobsDefined = true;
    }

    #[Given('a project with a paas file with a job accepting another exit code than 0')]
    public function aProjectWithAPaasFileWithAJobAcceptingAnotherExitCodeThan0(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-job-success-code.yaml';
    }

    #[Given('a project with a paas file with shared volumes')]
    public function aProjectWithAPaasFileWithSharedVolumes(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-shared-volumes.yaml';
        self::$sharedVolumesDefined = true;
    }

    #[Given('a project with a complete paas file with jobs with wrong version')]
    public function aProjectWithACompletePaasFileWithJobsWithWrongVersion(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-jobs-and-wrong-version.yaml';
        self::$jobsDefined = true;
    }

    #[Given('a project with a complete paas file without resources')]
    public function aProjectWithACompletePaasFileWithoutResource(): void
    {
        $this->paasFile = __DIR__ . '/paas.yaml';
        self::$quotasDefined = 'automatic';
    }

    #[Given('a project with a paas file using extends')]
    public function aProjectWithAPaasFileUsingExtends(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-extends.yaml';
        self::$quotasDefined = '';
    }

    #[Given('a project with a paas file with requirements')]
    public function aProjectWithAPaasFileWithRequirements(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-requires.yaml';
        self::$quotasDefined = '';
    }

    #[Given('a project with a paas file with requirements and enhancements')]
    public function aProjectWithAPaasFileWithRequirementsAndEnhancements(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-requires-and-enhancements.yaml';
        self::$quotasDefined = '';
    }

    #[Given('a project with a complete paas file with defaults')]
    public function aProjectWithAPaasFileWithDefaults(): void
    {
        $this->paasFile = __DIR__ . '/paas.with.defaults.yaml';
        self::$defaultsDefined = 'generic';
    }

    #[Given('a project with a complete paas file with defaults and no isolation')]
    public function aProjectWithAPaasFileWithDefaultsAndNoIsolation(): void
    {
        $this->paasFile = __DIR__ . '/paas.with.defaults-no-isolation.yaml';
        self::$defaultsDefined = 'no-isolation';
    }

    #[Given('a project with a complete paas file with defaults for the cluster')]
    public function aProjectWithAPaasFileWithDefaultsForTheCluster(): void
    {
        $this->paasFile = __DIR__ . '/paas.with.defaults-clusters.yaml';
        self::$defaultsDefined = 'cluster';
    }

    #[Given('a project with a complete paas file with partial resources')]
    public function aProjectWithAPaasFileWithPartialResources(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-partial-resources.yaml';
        self::$quotasDefined = 'partial';
    }

    #[Given('a project with a complete paas file with resources')]
    public function aProjectWithAPaasFileWithResources(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-resources.yaml';
        self::$quotasDefined = 'full';
    }

    #[Given('a project with a complete paas file with resources and relative quota')]
    public function aProjectWithAPaasFileWithResourcesAndRelativeQuota(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-resources-and-relative-quota.yaml';
        self::$quotasDefined = 'full';
    }

    #[Given('a project with a complete paas file with limited quota')]
    public function aProjectWithAPaasFileWithLimitedQuota(): void
    {
        $this->paasFile = __DIR__ . '/paas.with-quotas-exceeded.yaml';
        self::$quotasDefined = 'limited';
    }

    #[Given('extensions libraries provided by administrators')]
    public function extensionsLibrariesProvidedByAdministrators(): void
    {
        $this->additionalsParameters['teknoo.east.paas.compilation.ingresses_extends.library'] = [
            'demo-extends' => [
                'service' => [
                    'name' => 'demo',
                    'port' => 8080,
                ],
            ],
        ];

        $this->additionalsParameters['teknoo.east.paas.compilation.pods_extends.library'] = [
            'php-pods-extends' => [
                'replicas' => 2,
                'requires' => [
                    'x86_64',
                    'avx',
                ],
                'upgrade' => [
                    'max-upgrading-pods' => 2,
                    'max-unavailable-pods' => 1,
                ],
                'containers' => [
                    'php-run' => [
                        'image' => 'registry.teknoo.software/php-run',
                        'version' => 7.4,
                        'listen' => [8080],
                        'volumes' => [
                            'extra' => [
                                'from' => 'extra',
                                'mount-path' => '/opt/extra',
                            ],
                            'data' => [
                                'mount-path' => '/opt/data',
                                'persistent' => true,
                                'write-many' => false, #default it is at true because replicat is great than 1, force to 1
                                'storage-size' => '3Gi',
                            ],
                            'data-replicated' => [
                                'name' => 'data-replicated',
                                'mount-path' => '/opt/data-replicated',
                                'persistent' => true,
                                'storage-provider' => 'replicated-provider',
                                'storage-size' => '3Gi',
                                //'write-many' => true, default it is at true because replicat is great than 1, force to 1
                            ],
                            'map' => [
                                'mount-path' => '/map',
                                'from-map' => 'map2',
                            ],
                        ],
                        'variables' => [
                            'SERVER_SCRIPT' => '${SERVER_SCRIPT}',
                        ],
                        'healthcheck' => [
                            'initial-delay-seconds' => 10,
                            'period-seconds' => 30,
                            'probe' => [
                                'command' => ['ps', 'aux', 'php'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->additionalsParameters['teknoo.east.paas.compilation.containers_extends.library'] = [
            'bash-extends' => [
                'image' => 'registry.hub.docker.com/bash',
                'version' => 'alpine',
            ],
        ];

        $this->additionalsParameters['teknoo.east.paas.compilation.services_extends.library'] = [
            'php-pods-extends' => [
                'pod' => 'php-pods',
                'internal' => false,
                'protocol' => Transport::Tcp->value,
                'ports' => [
                    [
                        'listen' => 9876,
                        'target' => 8080,
                    ],
                ],
            ],
        ];
    }

    #[Given('validator for requirements')]
    public function aValidatorForRequirements(): void
    {
        $this->sfContainer->get(FeaturesRequirementCompiler::class)->addValidator(
            new class () implements ValidatorInterface {
                public function __invoke(Set $requirements): void
                {
                    $requirements->validate('set1');
                    $requirements->validate('set2');
                }
            }
        );
    }

    #[Given('a job workspace agent')]
    public function aJobWorkspaceAgent(): void
    {
        $workspace = new readonly class ($this->paasFile) implements JobWorkspaceInterface {
            use ImmutableTrait;

            public function __construct(
                private ?string $paasFile,
            ) {
            }

            public function setJob(JobUnitInterface $job): JobWorkspaceInterface
            {
                return $this;
            }

            public function clean(): JobWorkspaceInterface
            {
                return $this;
            }

            public function writeFile(FileInterface $file, ?callable $return = null): JobWorkspaceInterface
            {
                return $this;
            }

            public function prepareRepository(CloningAgentInterface $cloningAgent): JobWorkspaceInterface
            {
                return $this;
            }

            public function loadDeploymentIntoConductor(
                ConductorInterface $conductor,
                PromiseInterface $promise
            ): JobWorkspaceInterface {
                if (empty($this->paasFile) || !file_exists($this->paasFile)) {
                    throw new RuntimeException('Error, the paas file was not defined for this test');
                }

                $conf = file_get_contents($this->paasFile);

                $conductor->prepare(
                    $conf,
                    $promise
                );

                return $this;
            }

            public function hasDirectory(string $path, PromiseInterface $promise): JobWorkspaceInterface
            {
                $promise->success();

                return $this;
            }

            public function runInRepositoryPath(callable $callback): JobWorkspaceInterface
            {
                $callback('/foo');

                return $this;
            }

        };

        $this->sfContainer->set(
            JobWorkspaceInterface::class,
            $workspace
        );
    }

    #[Given('a git cloning agent')]
    public function aGitCloningAgent(): void
    {
        $cloningAgent = new class () implements CloningAgentInterface {
            use ImmutableTrait;

            private ?JobWorkspaceInterface $workspace = null;

            public function configure(
                SourceRepositoryInterface $repository,
                JobWorkspaceInterface $workspace
            ): CloningAgentInterface {
                $that = clone $this;

                $that->workspace = $workspace;

                return $that;
            }

            public function run(): CloningAgentInterface
            {
                $this->workspace->prepareRepository($this);

                return $this;
            }

            public function cloningIntoPath(string $jobRootPath, string $repositoryFolder): CloningAgentInterface
            {
                return $this;
            }
        };

        $this->sfContainer->set(
            CloningAgentInterface::class,
            $cloningAgent
        );
    }

    #[Given('a composer hook as hook builder')]
    public function aComposerHookAsHookBuilder(): void
    {
        $hook = new HookMock();

        $hooks = ['composer' => clone $hook, 'hook-id-foo' => clone $hook];
        $collection = new readonly class ($hooks) implements HooksCollectionInterface {
            private iterable $hooks;

            public function __construct(iterable $hooks)
            {
                $this->hooks = $hooks;
            }

            public function getIterator(): Traversable
            {
                yield from $this->hooks;
            }
        };

        $this->sfContainer->set(
            HooksCollectionInterface::class,
            $collection
        );
    }

    #[Given('an image builder')]
    public function anImageBuilder(): void
    {
        $builder = new class ($this) implements BuilderInterface {
            public function __construct(
                private FeatureContext $context
            ) {
            }

            public function configure(string $projectId, string $url, ?IdentityInterface $auth): BuilderInterface
            {
                return clone $this;
            }

            public function buildImages(
                CompiledDeploymentInterface $compiledDeployment,
                string $workingPath,
                PromiseInterface $promise
            ): BuilderInterface {
                if ($this->context->slowBuilder) {
                    for ($i = 0; $i <= $this->context->loopCountToWait; ++$i) {
                        $x = str_repeat('x', $this->context::STR_REPEAT_FOR_SIMULATION);
                    }
                }

                $promise->success('foo');

                return $this;
            }

            public function buildVolumes(
                CompiledDeploymentInterface $compiledDeployment,
                string $workingPath,
                PromiseInterface $promise
            ): BuilderInterface {
                $promise->success('bar');

                return $this;
            }
        };

        $this->sfContainer->set(
            BuilderInterface::class,
            $builder
        );
    }

    #[Given('simulate a very slowly database')]
    public function simulateAVerySlowlyDatabase(): void
    {
        $this->slowDb = true;
    }

    #[Given('simulate a too long image building')]
    public function simulateATooLongImageBuilding(): void
    {
        $this->slowBuilder = true;
    }

    #[Given('a cluster client')]
    public function aClusterClient(): void
    {
        $client = new class () implements DriverInterface {
            public function configure(
                string $url,
                ?IdentityInterface $identity,
                DefaultsBag $defaultsBag,
                string $namespace,
                bool $useHierarchicalNamespaces,
            ): DriverInterface {
                return clone $this;
            }

            public function deploy(
                CompiledDeploymentInterface $compiledDeployment,
                PromiseInterface $promise
            ): DriverInterface {
                $promise->success(['foo' => 'bar']);

                return $this;
            }

            public function expose(
                CompiledDeploymentInterface $compiledDeployment,
                PromiseInterface $promise
            ): DriverInterface {
                $promise->success(['foo' => 'bar']);
                return $this;
            }
        };

        $this->sfContainer->get(Directory::class)->register('behat', $client);
    }

    #[Given('an OCI builder')]
    public function anOciBuilder(): void
    {
        $generator = new Generator();
        $mock = $generator->testDouble(
            type: Process::class,
            mockObject: true,
            callOriginalConstructor: false,
            callOriginalClone: false,
        );

        $mock->expects(new AnyInvokedCountMatcher())
            ->method('isSuccessful')
            ->willReturnCallback(
                function (): true {
                    if ($this->slowBuilder) {
                        for ($i = 0; $i <= $this->loopCountToWait; ++$i) {
                            $x = str_repeat('x', self::STR_REPEAT_FOR_SIMULATION);
                        }
                    }

                    return true;
                }
            );

        $this->sfContainer->set(
            ProcessFactoryInterface::class,
            new readonly class ($mock) implements ProcessFactoryInterface {
                public function __construct(
                    private Process $process,
                ) {
                }

                public function __invoke(string $cwd): Process
                {
                    return $this->process;
                }
            }
        );

        $this->sfContainer->get(DiContainer::class)->set(
            'teknoo.east.paas.img_builder.build.platforms',
            'kubernetes',
        );
    }

    #[Given('a kubernetes client')]
    public function aKubernetesClient(): void
    {
        $generator = new Generator();
        $mock = $generator->testDouble(
            type: Client::class,
            mockObject: true,
            callOriginalConstructor: false,
            callOriginalClone: false,
        );

        $repoMock = $generator->testDouble(
            type: Repository::class,
            mockObject: true,
            callOriginalConstructor: false,
            callOriginalClone: false,
        );

        $mock->expects(new AnyInvokedCountMatcher())
            ->method('__call')
            ->willReturn($repoMock);

        if (null !== self::$clusterGitVersion) {
            if ('' === self::$clusterGitVersion) {
                $mock->expects(new AnyInvokedCountMatcher())
                    ->method('version')
                    ->willReturn(
                        [],
                    );
            } else {
                $mock->expects(new AnyInvokedCountMatcher())
                    ->method('version')
                    ->willReturn(
                        ['gitVersion' => self::$clusterGitVersion],
                    );
            }
        }

        $this->manifests = [];
        $repoMock->expects(new AnyInvokedCountMatcher())
            ->method('apply')
            ->willReturnCallback(
                function (Model $model): array {
                    $this->manifests[$model::class][] = $model->toArray();

                    return ['foo'];
                }
            );

        $this->sfContainer->set(
            ClientFactoryInterface::class,
            //Scoped, like the real factory, so the scenarios run the same driver path as production
            new readonly class ($mock) implements ScopedClientFactoryInterface {
                public function __construct(
                    private Client $client,
                ) {
                }

                public function __invoke(
                    string $master,
                    ?ClusterCredentials $credentials,
                    ?RepositoryRegistry $repositoryRegistry = null
                ): Client {
                    return $this->client;
                }

                public function withClient(
                    string $master,
                    #[SensitiveParameter] ?ClusterCredentials $credentials,
                    callable $callback,
                    ?RepositoryRegistry $repositoryRegistry = null,
                ): ScopedClientFactoryInterface {
                    $callback($this->client);

                    return $this;
                }
            }
        );

        $this->clusterType = 'kubernetes';
    }

    #[Given('a docker-compose orchestrator')]
    public function aDockerComposeOrchestrator(): void
    {
        $this->composeArtifacts = [];
        $this->traefikArtifacts = [];
        $this->referencedFiles = [];

        //Drive the real DockerCompose Driver against an in-memory Flysystem instead of the disk-backed
        //LocalFilesystemAdapter wired by di.php, so the scenario never alters the filesystem. The mocked
        //Ansible process reads the artifacts the Driver wrote back from this same in-memory filesystem.
        $workspaceFilesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $this->composeWorkspaceFilesystem = $workspaceFilesystem;

        $templatesDir = dirname(__DIR__, 2) . '/infrastructures/DockerCompose/templates';
        $templatesFilesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $templatesFilesystem->write(
            'deploy.yml.template',
            (string) file_get_contents($templatesDir . '/deploy.yml.template'),
        );
        $templatesFilesystem->write(
            'expose.yml.template',
            (string) file_get_contents($templatesDir . '/expose.yml.template'),
        );

        $capture = function (string $playbookPath) use ($workspaceFilesystem): void {
            //The Driver builds the runner-facing playbook path as "{workspaceRoot}/{workingDir}/{stage}.yml"
            //but writes through the filesystem with the relative "{workingDir}/...". workingDir is a single
            //path segment, so basename(dirname()) recovers it whatever the (here empty) workspaceRoot is.
            $playbookName = basename($playbookPath);
            $workingDir = basename(dirname($playbookPath));

            $playbookRelative = $workingDir . '/' . $playbookName;
            if ($workspaceFilesystem->fileExists($playbookRelative)) {
                $this->composeArtifacts[$playbookName] = $workspaceFilesystem->read($playbookRelative);
            }

            //The full Compose Specification file is produced during the deploy stage (services, networks,
            //volumes, ...); the expose stage rewrites a near-empty compose.yaml, so only the deploy one is kept.
            $composeRelative = $workingDir . '/compose.yaml';
            if ('deploy.yml' === $playbookName && $workspaceFilesystem->fileExists($composeRelative)) {
                $this->composeArtifacts['compose.yaml'] = $workspaceFilesystem->read($composeRelative);

                //The config/secret files referenced by the Compose Specification are written next to it under
                //"configs/" and "secrets/" (Accumulator::getFiles()); capture their content keyed by the same
                //forward-slash relative path so they can be golden-compared like the Kubernetes ConfigMap/Secret
                //manifests. Only the deploy stage writes them.
                foreach (['configs', 'secrets'] as $subDir) {
                    $base = $workingDir . '/' . $subDir;
                    foreach ($workspaceFilesystem->listContents($base, true) as $item) {
                        if (!$item->isFile()) {
                            continue;
                        }

                        $relative = $subDir . '/' . substr($item->path(), strlen($base) + 1);
                        $this->referencedFiles[$relative] = $workspaceFilesystem->read($item->path());
                    }
                }
            }

            //The Traefik dynamic configuration is serialized to "<project>.yml" alongside the playbook on the
            //expose stage; capture every "*.yml" sibling but the playbooks themselves (deploy.yml/expose.yml).
            foreach ($workspaceFilesystem->listContents($workingDir, false) as $item) {
                if (!$item->isFile()) {
                    continue;
                }

                $name = basename($item->path());
                if (!str_ends_with($name, '.yml') || 'deploy.yml' === $name || 'expose.yml' === $name) {
                    continue;
                }

                $this->traefikArtifacts[$name] = $workspaceFilesystem->read($item->path());
            }
        };

        //The only mocked seam of the runner layer: the Symfony Process. Everything above it (the real
        //RunnerFactory resolving the SSH user and materializing the private key, and the real
        //SymfonyProcessRunner building the `ansible-playbook` command line) is exercised for real, so the
        //Driver's outputs are proven to reach the process layer.
        $processFactory = function (array $command, ?float $timeout) use ($workspaceFilesystem, $capture): Process {
            $this->ansibleRuns[] = [
                'command' => $command,
                'timeout' => $timeout,
            ];

            //$command[1] is the playbook absolute path, $command[3] the inventory one; both live in the
            //per-run working directory, recovered with the same basename(dirname()) trick as $capture.
            $stage = basename($command[1], '.yml');
            $inventoryRelative = basename(dirname($command[3])) . '/inventory.ini';
            if ($workspaceFilesystem->fileExists($inventoryRelative)) {
                $this->ansibleInventories[$stage] = $workspaceFilesystem->read($inventoryRelative);
            }

            //The materialized SSH private key must be read here: the runner returned by the RunnerFactory deletes
            //it as soon as the playbook has run.
            if ($workspaceFilesystem->fileExists(self::COMPOSE_KEY_FILE)) {
                $this->ansibleKeyFileContents[$stage] = $workspaceFilesystem->read(self::COMPOSE_KEY_FILE);
            }

            ($capture)($command[1]);

            //A fresh mock per call: the Driver runs two stages (deploy then expose) through two distinct
            //runners, so a single shared Process mock could not honour per-call expectations.
            $process = new Generator()->testDouble(
                type: Process::class,
                mockObject: true,
                callOriginalConstructor: false,
            );

            $process->expects(new AnyInvokedCountMatcher())->method('run');
            $process->method('isSuccessful')->willReturn(true);
            $process->method('getOutput')->willReturn('PLAY RECAP behat : ok=6 changed=4 failed=0');
            $process->method('getErrorOutput')->willReturn('');

            return $process;
        };

        //The real factory, pointed at the same in-memory workspace so the private key never touches the disk,
        //with a deterministic credentials directory name making the "--private-key" argument assertable. The name
        //cannot collide with the per-run "east-paas-compose-*" working directories $capture scans.
        $runnerFactory = new RunnerFactory(
            filesystem: $workspaceFilesystem,
            tmpDir: '',
            playbookBinary: 'ansible-playbook',
            timeout: self::COMPOSE_ANSIBLE_TIMEOUT,
            directoryNameFactory: static fn (): string => self::COMPOSE_CREDENTIALS_DIR,
            //Only overridden to inject the mocked $processFactory: the runner itself is the real one.
            runnerBuilder: static fn (
                string $playbookBinary,
                ?float $timeout,
                ?string $sshUser,
                ?string $privateKeyFile,
            ): RunnerInterface => new SymfonyProcessRunner(
                playbookBinary: $playbookBinary,
                timeout: $timeout,
                sshUser: $sshUser,
                privateKeyFile: $privateKeyFile,
                processFactory: $processFactory,
            ),
        );

        //Build the Driver directly with the in-memory filesystems and register it on the Directory (mirroring
        //aClusterClient), overriding the disk-backed driver di.php would otherwise provide.
        $driver = new DockerComposeDriver(
            runnerFactory: $runnerFactory,
            transcribers: $this->sfContainer->get(TranscriberCollectionInterface::class),
            workspaceFilesystem: $workspaceFilesystem,
            templatesFilesystem: $templatesFilesystem,
            workspaceRoot: '',
            tmpDirFactory: static fn (): string => 'east-paas-compose-' . uniqid('', true),
            templates: [
                'deploy' => 'deploy.yml.template',
                'expose' => 'expose.yml.template',
            ],
        );

        $this->sfContainer->get(Directory::class)->register('docker-compose', $driver);

        $this->clusterType = 'docker-compose';
    }

    #[Given('a cluster supporting hierarchical namespace')]
    public function aClusterSupportingHierarchicalNamespace(): void
    {
        self::$useHnc = true;
    }

    #[Given('the kubernetes cluster runs version :version')]
    public function theKubernetesClusterRunsVersion(string $version): void
    {
        self::$versionLevel = $version;
        $this->additionalsParameters['teknoo.east.paas.kubernernes.version_level'] = $version;
    }

    #[Given('the kubernetes cluster reports gitVersion :gitVersion')]
    public function theKubernetesClusterReportsGitVersion(string $gitVersion): void
    {
        self::$clusterGitVersion = $gitVersion;
    }

    #[Given('the kubernetes cluster cannot return its version')]
    public function theKubernetesClusterCannotReturnItsVersion(): void
    {
        self::$clusterGitVersion = '';
    }

    #[Given('a custom backend protocol annotation mapper for Traefik')]
    public function aCustomBackendProtocolAnnotationMapperForTraefik(): void
    {
        $this->additionalsParameters['teknoo.east.paas.kubernetes.ingress.backend_annotations_mapper'] =
            static function (?string $provider, bool $isHttpsBackend): array {
                if ('traefik' === $provider) {
                    return [
                        'traefik.ingress.kubernetes.io/protocol' => match ($isHttpsBackend) {
                            false => 'http',
                            true => 'https',
                        }
                    ];
                }

                return [];
            };
    }

    public static function compareCD(CompiledDeploymentInterface $cd): void
    {
        $ecd = (include('expectedCD.php'))(
            self::$projectPrefix,
            self::$quotasDefined,
            self::$defaultsDefined,
            strtolower(trim((string)preg_replace('#[^A-Za-z0-9-]+#', '', (string) self::$projectName))),
            self::$jobsDefined,
            self::$conditionsDefined,
            self::$ingressProvider,
            self::$exposeShortcutsDefined,
            self::$sharedVolumesDefined,
        );
        //TO avoid circural references in var_export
        $tcd = clone $cd;
        $ro = new ReflectionObject($tcd);
        $rp = $ro->getProperty('defaultsBag');
        $rp->setValue($tcd, $tbag = clone $rp->getValue($tcd));
        $ro = new ReflectionObject($tbag);
        $rp = $ro->getProperty('children');
        $child = $rp->getValue($tbag);
        if (!empty($child)) {
            $rp->setValue($tbag, ['behat-cluster' => clone $child['behat-cluster']]);
        }

        $tcd->compileDefaultsBags(
            'behat-cluster',
            function (DefaultsBag $bag): void {
                $ro = new ReflectionObject($bag);
                $ro->getProperty('parent')->setValue($bag, null);
            }
        );
        $ecd->compileDefaultsBags(
            'behat-cluster',
            function (DefaultsBag $bag): void {
                $ro = new ReflectionObject($bag);
                $ro->getProperty('parent')->setValue($bag, null);
            }
        );
        Assert::assertEquals(
            var_export($ecd, true),
            var_export($tcd, true)
        );
        self::$CDCompared = true;
    }


    #[Then('some Kubernetes manifests have been created')]
    #[Then('some Kubernetes v:effectiveVersion manifests have been created')]
    public function someKubernetesManifestsHaveBeenCreated(?string $effectiveVersion = null): void
    {
        $versionLevel = $effectiveVersion ?? self::$versionLevel;
        $hncSuffix = self::$hncSuffix;
        $nameHnc = trim($hncSuffix, '-');

        $prefix = self::$projectPrefix;
        if (!empty($prefix)) {
            $prefix .= '-';
        }

        if (self::$sharedVolumesDefined) {
            $this->assertKubernetesManifests($this->expectedManifestsWithSharedVolumes($prefix));

            return;
        }

        $hncManifest = '';
        if (self::$useHnc) {
            $hncManifest = <<<"EOF"
"Teknoo\\Kubernetes\\Model\\SubnamespaceAnchor": [
        {
            "metadata": {
                "name": "{$nameHnc}",
                "namespace": "behat-test",
                "labels": {
                    "name": "behat-test{$hncSuffix}"
                }
            }
        }
    ],

EOF;
        }

        $secret = base64_encode($prefix . 'world');

        $prefixResource = ', "resources": ';
        $automaticResources = $prefixResource . json_encode(
            [
                    'requests' => [
                        'cpu' => '200m',
                        'memory' => '21474836',
                    ],
                    'limits' => [
                        'cpu' => '1.600',
                        'memory' => '171798691',
                    ],
                ],
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT,
        );

        $storageClass = match (self::$defaultsDefined) {
            'system' => 'system-defaults-storage-identifiers',
            'generic' => 'user-default-behat-provider',
            'no-isolation' => 'user-default-behat-provider',
            'cluster' => 'cluster-default-behat-provider',
            'job-generic' => 'job-default-behat-provider',
            'job-cluster' => 'job-cluster-default-behat-provider',
            default => 'nfs',
        };

        $imagePullSecrets = match (self::$defaultsDefined) {
            'system' => ', "imagePullSecrets": [{"name": "system-oci-registry-behat"}]',
            'generic', 'cluster', 'no-isolation' => ', "imagePullSecrets": [{"name": "oci-registry-behat"}]',
            'job-generic', 'job-cluster' => ', "imagePullSecrets": [{"name": "oci-registry-behat-job"}]',
            default => '',
        };

        $phpRunResources = match (self::$quotasDefined) {
            'automatic' => $automaticResources,
            'partial' => $prefixResource . json_encode(
                [
                        'requests' => [
                            'cpu' => '68m',
                            'memory' => '10066329',
                        ],
                        'limits' => [
                            'cpu' => '561m',
                            'memory' => '80Mi',
                        ],
                    ],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            'full' => $prefixResource . json_encode(
                [
                        'requests' => [
                            'cpu' => '200m',
                            'memory' => '64Mi',
                        ],
                        'limits' => [
                            'cpu' => '500m',
                            'memory' => '96Mi',
                        ],
                    ],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            default => ''
        };

        $shellResources = match (self::$quotasDefined) {
            'automatic' => $automaticResources,
            'partial' => $prefixResource . json_encode(
                [
                        'requests' => [
                            'cpu' => '100m',
                            'memory' => '10066329',
                        ],
                        'limits' => [
                            'cpu' => '100m',
                            'memory' => '80Mi',
                        ],
                    ],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            'full' => $prefixResource . json_encode(
                [
                        'requests' => [
                            'cpu' => '100m',
                            'memory' => '32Mi',
                        ],
                        'limits' => [
                            'cpu' => '100m',
                            'memory' => '32Mi',
                        ],
                    ],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            default => ''
        };

        $nginxResources = match (self::$quotasDefined) {
            'automatic' => $automaticResources,
            'partial' => $prefixResource . json_encode(
                [
                        'requests' => [
                            'cpu' => '68m',
                            'memory' => '10066329',
                        ],
                        'limits' => [
                            'cpu' => '561m',
                            'memory' => '80Mi',
                        ],
                    ],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            'full' => $prefixResource . json_encode(
                [
                        'requests' => [
                            'cpu' => '200m',
                            'memory' => '64Mi',
                        ],
                        'limits' => [
                            'cpu' => '200m',
                            'memory' => '64Mi',
                        ],
                    ],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            default => ''
        };

        $wafResources = match (self::$quotasDefined) {
            'automatic' => $automaticResources,
            'partial', 'full' => $prefixResource . json_encode(
                [
                        'requests' => [
                            'cpu' => '100m',
                            'memory' => '64Mi',
                        ],
                        'limits' => [
                            'cpu' => '100m',
                            'memory' => '64Mi',
                        ],
                    ],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            default => ''
        };

        $blackfireResources = match (self::$quotasDefined) {
            'automatic' => $automaticResources,
            'partial', 'full' => $prefixResource . json_encode(
                [
                        'requests' => [
                            'cpu' => '100m',
                            'memory' => '128Mi',
                        ],
                        'limits' => [
                            'cpu' => '100m',
                            'memory' => '128Mi',
                        ],
                    ],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            default => ''
        };

        $jobPersistentVolumeClaim = match (self::$jobsDefined) {
            true => ',' . PHP_EOL
                . json_encode(
                    [
                        "metadata" => [
                            "name" => "{$prefix}data-b424d-43879-43879",
                            "namespace" => "behat-test",
                            "labels" => [
                                "name" => "{$prefix}data-b424d-43879-43879"
                            ]
                        ],
                        "spec" => [
                            "accessModes" => [
                                "ReadWriteOnce"
                            ],
                            "storageClassName" => "nfs",
                            "resources" => [
                                "requests" => [
                                    "storage" => "3Gi"
                                ]
                            ]
                        ]
                    ],
                    JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
                ),
            false => '',
        };

        $ingressClassName = match (self::$ingressProvider) {
            '' => '',
            default => '"ingressClassName": "' . self::$ingressProvider . '",',
        };

        $ingressBackendProtocol = match (self::$ingressProvider) {
            'traefik' => '"traefik.ingress.kubernetes.io/protocol": "https"',
            default => '"nginx.ingress.kubernetes.io/backend-protocol": "HTTPS"',
        };

        $phpServicePrefix = match (self::$ingressProvider) {
            'traefik' => 'https-',
            default => '',
        };

        if (self::$exposeShortcutsDefined) {
            $phpServiceName = 'php-pods-php-run';
        } else {
            $phpServiceName = 'php-service';
        }
        if (self::$exposeShortcutsDefined) {
            $demoServiceName = 'demo-nginx';
        } else {
            $demoServiceName = 'demo';
        }

        $useImageVolumes = version_compare($versionLevel, '1.32', '>=');
        $useHostUsers = version_compare($versionLevel, '1.36', '>=');

        $hostUsersInline = '';
        if ($useHostUsers) {
            if ('no-isolation' === self::$defaultsDefined) {
                $hostUsersInline = ', "hostUsers": true';
            } else {
                $hostUsersInline = ', "hostUsers": false';
            }
        }

        $statefulSetMaxUnavailable = 'null';
        if (version_compare($versionLevel, '1.37', '>=')) {
            $statefulSetMaxUnavailable = '1';
        }

        if ($useImageVolumes) {
            $populatedMountSubPath = ",\n                                        \"subPath\": \"foo/bar\"";
        } else {
            $populatedMountSubPath = '';
        }

        $jobInitContainerBlock = '';
        if (!$useImageVolumes) {
            $jobInitContainerBlock = <<<JSON
,
                        "initContainers": [
                            {
                                "name": "extra-foobarproject",
                                "image": "https://foo.bar/extra-foobarproject",
                                "imagePullPolicy": "Always",
                                "volumeMounts": [
                                    {
                                        "name": "extra-foobarproject-volume",
                                        "mountPath": "/opt/extra",
                                        "readOnly": false
                                    }
                                ],
                                "env": [
                                    {
                                        "name": "MOUNT_PATH",
                                        "value": "/opt/extra"
                                    }
                                ]
                            }
                        ]
JSON;
        }

        $deploymentInitContainerBlock = '';
        if (!$useImageVolumes) {
            $deploymentInitContainerBlock = <<<JSON
,
                        "initContainers": [
                            {
                                "name": "extra-foobarproject",
                                "image": "https://foo.bar/extra-foobarproject",
                                "imagePullPolicy": "Always",
                                "volumeMounts": [
                                    {
                                        "name": "extra-foobarproject-volume",
                                        "mountPath": "/opt/extra",
                                        "readOnly": false
                                    }
                                ],
                                "env": [
                                    {
                                        "name": "MOUNT_PATH",
                                        "value": "/opt/extra"
                                    }
                                ]{$phpRunResources}
                            }
                        ]
JSON;
        }

        if ($useImageVolumes) {
            $populatedVolumeEntry = <<<JSON
{
                                "name": "extra-foobarproject-volume",
                                "image": {
                                    "reference": "https://foo.bar/extra-foobarproject",
                                    "pullPolicy": "Always"
                                }
                            }
JSON;
        } else {
            $populatedVolumeEntry = <<<JSON
{
                                "name": "extra-foobarproject-volume",
                                "emptyDir": []
                            }
JSON;
        }

        $jobsManifest = '';
        if (self::$jobsDefined) {
            $jobsManifest = <<<"EOF"
    "Teknoo\\Kubernetes\\Model\\Job": [
        {
            "metadata": {
                "name": "{$prefix}job-init-init-var-job",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}job-init"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "completions": 3,
                "completionMode": "Indexed",
                "parallelism": 3,
                "template": {
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "init-var"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "init-var",
                                "image": "registry.hub.docker.com/bash:alpine",
                                "imagePullPolicy": "Always"
                            }
                        ]{$hostUsersInline},
                        "restartPolicy": "Never"
                    }
                },
                "activeDeadlineSeconds": 10,
                "ttlSecondsAfterFinished": 20
            }
        },
        {
            "metadata": {
                "name": "{$prefix}job-init-update-job",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}job-init"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "completions": 3,
                "completionMode": "Indexed",
                "parallelism": 3,
                "template": {
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "update"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "update",
                                "image": "registry.hub.docker.com/bash:alpine",
                                "imagePullPolicy": "Always"
                            }
                        ]{$hostUsersInline},
                        "restartPolicy": "Never"
                    }
                },
                "activeDeadlineSeconds": 10,
                "ttlSecondsAfterFinished": 20
            }
        },
        {
            "metadata": {
                "name": "{$prefix}job-init-init-var-job",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}job-init"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "completions": 3,
                "completionMode": "Indexed",
                "parallelism": 3,
                "template": {
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "init-var"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "init-var",
                                "image": "registry.hub.docker.com/bash:alpine",
                                "imagePullPolicy": "Always"
                            }
                        ]{$hostUsersInline},
                        "restartPolicy": "Never"
                    }
                },
                "activeDeadlineSeconds": 10,
                "ttlSecondsAfterFinished": 20
            }
        },
        {
            "metadata": {
                "name": "{$prefix}job-init-update-job",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}job-init"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "completions": 3,
                "completionMode": "Indexed",
                "parallelism": 3,
                "template": {
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "update"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "update",
                                "image": "registry.hub.docker.com/bash:alpine",
                                "imagePullPolicy": "Always"
                            }
                        ]{$hostUsersInline},
                        "restartPolicy": "Never"
                    }
                },
                "activeDeadlineSeconds": 10,
                "ttlSecondsAfterFinished": 20
            }
        },
        {
            "metadata": {
                "name": "{$prefix}job-translation-php-translation-job",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}job-translation"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "completions": 1,
                "completionMode": "NonIndexed",
                "parallelism": 1,
                "template": {
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "php-translation"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "php-translation",
                                "image": "https://foo.bar/php-run:7.4-b424d-43879-43879-prod",
                                "imagePullPolicy": "Always",
                                "envFrom": [
                                    {
                                        "configMapRef": {
                                            "name": "{$prefix}map2-map"
                                        }
                                    }
                                ],
                                "env": [
                                    {
                                        "name": "SERVER_SCRIPT",
                                        "value": "/opt/app/src/server.php"
                                    },
                                    {
                                        "name": "KEY0",
                                        "valueFrom": {
                                            "configMapKeyRef": {
                                                "name": "{$prefix}map1-map",
                                                "key": "key0"
                                            }
                                        }
                                    }
                                ],
                                "volumeMounts": [
                                    {
                                        "name": "extra-foobarproject-volume",
                                        "mountPath": "/opt/extra",
                                        "readOnly": true{$populatedMountSubPath}
                                    },
                                    {
                                        "name": "data-b424d-43879-43879-volume",
                                        "mountPath": "/opt/data",
                                        "readOnly": false
                                    },
                                    {
                                        "name": "data-replicated-volume",
                                        "mountPath": "/opt/data-replicated",
                                        "readOnly": false
                                    },
                                    {
                                        "name": "map-volume",
                                        "mountPath": "/map",
                                        "readOnly": false
                                    },
                                    {
                                        "name": "vault-volume",
                                        "mountPath": "/vault",
                                        "readOnly": false
                                    }
                                ]
                            }
                        ]{$hostUsersInline},
                        "restartPolicy": "Never"{$jobInitContainerBlock},
                        "volumes": [
                            {$populatedVolumeEntry},
                            {
                                "name": "data-b424d-43879-43879-volume",
                                "persistentVolumeClaim": {
                                    "claimName": "{$prefix}data-b424d-43879-43879"
                                }
                            },
                            {
                                "name": "data-replicated-volume",
                                "persistentVolumeClaim": {
                                    "claimName": "{$prefix}data-replicated"
                                }
                            },
                            {
                                "name": "map-volume",
                                "configMap": {
                                    "name": "{$prefix}map2-map"
                                }
                            },
                            {
                                "name": "vault-volume",
                                "secret": {
                                    "secretName": "{$prefix}volume-vault-secret"
                                }
                            }
                        ]
                    }
                },
                "podFailurePolicy": {
                    "rules": [
                        {
                            "action": "FailJob",
                            "onExitCodes": {
                                "operator": "In",
                                "values": [
                                    1
                                ],
                                "containerName": "php-translation"
                            }
                        }
                    ]
                }
            }
        }
    ],
    "Teknoo\\Kubernetes\\Model\\CronJob": [
        {
            "metadata": {
                "name": "{$prefix}job-backup-backup-cronjob",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}job-backup"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "schedule": "0 */3 * * *",
                "jobTemplate": {
                    "spec": {
                        "completions": 1,
                        "completionMode": "NonIndexed",
                        "parallelism": 1,
                        "template": {
                            "spec": {
                                "hostAliases": [
                                    {
                                        "hostnames": [
                                            "backup"
                                        ],
                                        "ip": "127.0.0.1"
                                    }
                                ],
                                "containers": [
                                    {
                                        "name": "backup",
                                        "image": "registry.hub.docker.com/backup:alpine",
                                        "imagePullPolicy": "Always"
                                    }
                                ]{$hostUsersInline},
                                "restartPolicy": "OnFailure"
                            }
                        },
                        "ttlSecondsAfterFinished": 3600
                    }
                }
            }
        }
    ],
EOF;
        }

        $excepted = <<<"EOF"
{
    $hncManifest"Teknoo\\Kubernetes\\Model\\Secret": [
        {
            "metadata": {
                "name": "{$prefix}map-vault-secret",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}map-vault"
                }
            },
            "type": "Opaque",
            "data": {
                "key1": "dmFsdWUx",
                "key2": "Zm9v"
            }
        },
        {
            "metadata": {
                "name": "{$prefix}map-vault2-secret",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}map-vault2"
                }
            },
            "type": "Opaque",
            "data": {
                "hello": "$secret"
            }
        },
        {
            "metadata": {
                "name": "{$prefix}volume-vault-secret",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}volume-vault"
                }
            },
            "type": "foo",
            "data": {
                "foo": "YmFy",
                "bar": "Zm9v"
            }
        }
    ],
    "Teknoo\\Kubernetes\\Model\\ConfigMap": [
        {
            "metadata": {
                "name": "{$prefix}map1-map",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}map1"
                }
            },
            "data": {
                "key1": "value1",
                "key2": "foo"
            }
        },
        {
            "metadata": {
                "name": "{$prefix}map2-map",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}map2"
                }
            },
            "data": {
                "foo": "bar",
                "bar": "{$prefix}foo"
            }
        }
    ],
    "Teknoo\\Kubernetes\\Model\\PersistentVolumeClaim": [
        {
            "metadata": {
                "name": "{$prefix}data-09597-1e225",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}data-09597-1e225"
                }
            },
            "spec": {
                "accessModes": [
                    "ReadWriteOnce"
                ],
                "storageClassName": "{$storageClass}",
                "resources": {
                    "requests": {
                        "storage": "3Gi"
                    }
                }
            }
        },
        {
            "metadata": {
                "name": "{$prefix}data-replicated",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}data-replicated"
                }
            },
            "spec": {
                "accessModes": [
                    "ReadWriteMany"
                ],
                "storageClassName": "replicated-provider",
                "resources": {
                    "requests": {
                        "storage": "3Gi"
                    }
                }
            }
        }$jobPersistentVolumeClaim
    ],
    "Teknoo\\Kubernetes\\Model\\Deployment": [
        {
            "metadata": {
                "name": "{$prefix}shell-dplmt",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}shell"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "replicas": 1,
                "strategy": {
                    "type": "RollingUpdate",
                    "rollingUpdate": {
                        "maxSurge": 1,
                        "maxUnavailable": 0
                    }
                },
                "selector": {
                    "matchLabels": {
                        "name": "{$prefix}shell"
                    }
                },
                "template": {
                    "metadata": {
                        "name": "{$prefix}shell-pod",
                        "namespace": "behat-test{$hncSuffix}",
                        "labels": {
                            "name": "{$prefix}shell",
                            "vname": "{$prefix}shell-v1"
                        }
                    },
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "sleep"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "sleep",
                                "image": "registry.hub.docker.com/bash:alpine",
                                "imagePullPolicy": "Always"$shellResources
                            }
                        ]{$hostUsersInline}$imagePullSecrets
                    }
                }
            }
        },
        {
            "metadata": {
                "name": "{$prefix}demo-dplmt",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}demo"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "replicas": 1,
                "strategy": {
                    "type": "Recreate",
                    "rollingUpdate": null
                },
                "selector": {
                    "matchLabels": {
                        "name": "{$prefix}demo"
                    }
                },
                "template": {
                    "metadata": {
                        "name": "{$prefix}demo-pod",
                        "namespace": "behat-test{$hncSuffix}",
                        "labels": {
                            "name": "{$prefix}demo",
                            "vname": "{$prefix}demo-v1"
                        }
                    },
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "nginx",
                                    "waf",
                                    "blackfire"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "nginx",
                                "image": "https://foo.bar/nginx:alpine-2a975-5be1e-prod",
                                "imagePullPolicy": "Always",
                                "ports": [
                                    {
                                        "containerPort": 8080
                                    },
                                    {
                                        "containerPort": 8181
                                    }
                                ],
                                "livenessProbe": {
                                    "initialDelaySeconds": 10,
                                    "periodSeconds": 30,
                                    "httpGet": {
                                        "path": "/status",
                                        "port": 8080,
                                        "scheme": "HTTPS"
                                    },
                                    "successThreshold": 3,
                                    "failureThreshold": 2
                                }$nginxResources
                            },
                            {
                                "name": "waf",
                                "image": "registry.hub.docker.com/library/waf:alpine",
                                "imagePullPolicy": "Always",
                                "ports": [
                                    {
                                        "containerPort": 8181
                                    }
                                ],
                                "livenessProbe": {
                                    "initialDelaySeconds": 10,
                                    "periodSeconds": 30,
                                    "tcpSocket": {
                                        "port": 8181
                                    },
                                    "successThreshold": 1,
                                    "failureThreshold": 1
                                }$wafResources
                            },
                            {
                                "name": "blackfire",
                                "image": "blackfire/blackfire:2-prod",
                                "imagePullPolicy": "Always",
                                "ports": [
                                    {
                                        "containerPort": 8307
                                    }
                                ],
                                "env": [
                                    {
                                        "name": "BLACKFIRE_SERVER_ID",
                                        "value": "foo"
                                    },
                                    {
                                        "name": "BLACKFIRE_SERVER_TOKEN",
                                        "value": "bar"
                                    }
                                ]$blackfireResources
                            }
                        ]{$hostUsersInline}$imagePullSecrets,
                        "securityContext": {
                            "fsGroup": 1000
                        }
                    }
                }
            }
        }
    ],
    "Teknoo\\Kubernetes\\Model\\StatefulSet": [
        {
            "metadata": {
                "name": "{$prefix}php-pods-sfset",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}php-pods"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "replicas": 2,
                "serviceName": "{$prefix}php-pods",
                "updateStrategy": {
                    "type": "RollingUpdate",
                    "rollingUpdate": {
                        "partition": 0,
                        "maxUnavailable": {$statefulSetMaxUnavailable}
                    }
                },
                "selector": {
                    "matchLabels": {
                        "name": "{$prefix}php-pods"
                    }
                },
                "template": {
                    "metadata": {
                        "name": "{$prefix}php-pods-pod",
                        "namespace": "behat-test{$hncSuffix}",
                        "labels": {
                            "name": "{$prefix}php-pods",
                            "vname": "{$prefix}php-pods-v1"
                        }
                    },
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "php-run"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "php-run",
                                "image": "https://foo.bar/php-run:7.4-09597-1e225-prod",
                                "imagePullPolicy": "Always",
                                "ports": [
                                    {
                                        "containerPort": 8080
                                    }
                                ],
                                "envFrom": [
                                    {
                                        "secretRef": {
                                            "name": "{$prefix}map-vault2-secret"
                                        }
                                    },
                                    {
                                        "configMapRef": {
                                            "name": "{$prefix}map2-map"
                                        }
                                    }
                                ],
                                "env": [
                                    {
                                        "name": "SERVER_SCRIPT",
                                        "value": "/opt/app/src/server.php"
                                    },
                                    {
                                        "name": "KEY1",
                                        "valueFrom": {
                                            "secretKeyRef": {
                                                "name": "{$prefix}map-vault-secret",
                                                "key": "key1"
                                            }
                                        }
                                    },
                                    {
                                        "name": "KEY2",
                                        "valueFrom": {
                                            "secretKeyRef": {
                                                "name": "{$prefix}map-vault-secret",
                                                "key": "key2"
                                            }
                                        }
                                    },
                                    {
                                        "name": "KEY0",
                                        "valueFrom": {
                                            "configMapKeyRef": {
                                                "name": "{$prefix}map1-map",
                                                "key": "key0"
                                            }
                                        }
                                    }
                                ],
                                "volumeMounts": [
                                    {
                                        "name": "extra-foobarproject-volume",
                                        "mountPath": "/opt/extra",
                                        "readOnly": true{$populatedMountSubPath}
                                    },
                                    {
                                        "name": "data-09597-1e225-volume",
                                        "mountPath": "/opt/data",
                                        "readOnly": false
                                    },
                                    {
                                        "name": "data-replicated-volume",
                                        "mountPath": "/opt/data-replicated",
                                        "readOnly": false
                                    },
                                    {
                                        "name": "map-volume",
                                        "mountPath": "/map",
                                        "readOnly": false
                                    },
                                    {
                                        "name": "vault-volume",
                                        "mountPath": "/vault",
                                        "readOnly": false
                                    }
                                ],
                                "livenessProbe": {
                                    "initialDelaySeconds": 10,
                                    "periodSeconds": 30,
                                    "exec": {
                                        "command": [
                                            "ps",
                                            "aux",
                                            "php"
                                        ]
                                    },
                                    "successThreshold": 1,
                                    "failureThreshold": 1
                                }$phpRunResources
                            }
                        ]{$hostUsersInline}$imagePullSecrets,
                        "affinity": {
                            "nodeAffinity": {
                                "requiredDuringSchedulingIgnoredDuringExecution": {
                                    "nodeSelectorTerms": [
                                        {
                                            "matchExpressions": [
                                                {
                                                    "key": "paas.east.teknoo.net/x86_64",
                                                    "operator": "Exists"
                                                },
                                                {
                                                    "key": "paas.east.teknoo.net/avx",
                                                    "operator": "Exists"
                                                }
                                            ]
                                        }
                                    ]
                                }
                            }
                        }{$deploymentInitContainerBlock},
                        "volumes": [
                            {$populatedVolumeEntry},
                            {
                                "name": "data-09597-1e225-volume",
                                "persistentVolumeClaim": {
                                    "claimName": "{$prefix}data-09597-1e225"
                                }
                            },
                            {
                                "name": "data-replicated-volume",
                                "persistentVolumeClaim": {
                                    "claimName": "{$prefix}data-replicated"
                                }
                            },
                            {
                                "name": "map-volume",
                                "configMap": {
                                    "name": "{$prefix}map2-map"
                                }
                            },
                            {
                                "name": "vault-volume",
                                "secret": {
                                    "secretName": "{$prefix}volume-vault-secret"
                                }
                            }
                        ]
                    }
                }
            }
        }
    ],$jobsManifest
    "Teknoo\\Kubernetes\\Model\\Service": [
        {
            "metadata": {
                "name": "{$prefix}{$phpServiceName}",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}{$phpServiceName}"
                }
            },
            "spec": {
                "selector": {
                    "name": "{$prefix}php-pods"
                },
                "type": "LoadBalancer",
                "ports": [
                    {
                        "name": "{$phpServicePrefix}{$phpServiceName}-9876",
                        "protocol": "TCP",
                        "port": 9876,
                        "targetPort": 8080
                    }
                ]
            }
        },
        {
            "metadata": {
                "name": "{$prefix}{$demoServiceName}",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}{$demoServiceName}"
                }
            },
            "spec": {
                "selector": {
                    "name": "{$prefix}demo"
                },
                "type": "ClusterIP",
                "ports": [
                    {
                        "name": "{$demoServiceName}-8080",
                        "protocol": "TCP",
                        "port": 8080,
                        "targetPort": 8080
                    },
                    {
                        "name": "{$demoServiceName}-8181",
                        "protocol": "TCP",
                        "port": 8181,
                        "targetPort": 8181
                    }
                ]
            }
        }
    ],
    "Teknoo\\Kubernetes\\Model\\Ingress": [
        {
            "metadata": {
                "name": "{$prefix}{$demoServiceName}-ingress",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}{$demoServiceName}"
                },
                "annotations": {
                    "foo2": "bar",
                    "foo": "bar"
                }
            },
            "spec": {
                "rules": [
                    {
                        "host": "demo-paas.teknoo.software",
                        "http": {
                            "paths": [
                                {
                                    "path": "/",
                                    "pathType": "Prefix",
                                    "backend": {
                                        "service": {
                                            "name": "{$prefix}{$demoServiceName}",
                                            "port": {
                                                "number": 8080
                                            }
                                        }
                                    }
                                },
                                {
                                    "path": "/php",
                                    "pathType": "Prefix",
                                    "backend": {
                                        "service": {
                                            "name": "{$prefix}{$phpServiceName}",
                                            "port": {
                                                "number": 9876
                                            }
                                        }
                                    }
                                }
                            ]
                        }
                    },
                    {
                        "host": "alias1.demo-paas.teknoo.software",
                        "http": {
                            "paths": [
                                {
                                    "path": "/",
                                    "pathType": "Prefix",
                                    "backend": {
                                        "service": {
                                            "name": "{$prefix}{$demoServiceName}",
                                            "port": {
                                                "number": 8080
                                            }
                                        }
                                    }
                                },
                                {
                                    "path": "/php",
                                    "pathType": "Prefix",
                                    "backend": {
                                        "service": {
                                            "name": "{$prefix}{$phpServiceName}",
                                            "port": {
                                                "number": 9876
                                            }
                                        }
                                    }
                                }
                            ]
                        }
                    },
                    {
                        "host": "alias2.demo-paas.teknoo.software",
                        "http": {
                            "paths": [
                                {
                                    "path": "/",
                                    "pathType": "Prefix",
                                    "backend": {
                                        "service": {
                                            "name": "{$prefix}{$demoServiceName}",
                                            "port": {
                                                "number": 8080
                                            }
                                        }
                                    }
                                },
                                {
                                    "path": "/php",
                                    "pathType": "Prefix",
                                    "backend": {
                                        "service": {
                                            "name": "{$prefix}{$phpServiceName}",
                                            "port": {
                                                "number": 9876
                                            }
                                        }
                                    }
                                }
                            ]
                        }
                    }
                ],
                "tls": [
                    {
                        "hosts": [
                            "demo-paas.teknoo.software",
                            "alias1.demo-paas.teknoo.software",
                            "alias2.demo-paas.teknoo.software"
                        ],
                        "secretName": "{$prefix}demo-vault-secret"
                    }
                ]
            }
        },
        {
            "metadata": {
                "name": "{$prefix}demo-secure-ingress",
                "namespace": "behat-test{$hncSuffix}",
                "labels": {
                    "name": "{$prefix}demo-secure"
                },
                "annotations": {
                    "foo": "bar",
                    {$ingressBackendProtocol}
                }
            },
            "spec": {
                "rules": [
                    {
                        "host": "demo-secure.teknoo.software",
                        "http": {
                            "paths": [
                                {
                                    "path": "/",
                                    "pathType": "Prefix",
                                    "backend": {
                                        "service": {
                                            "name": "{$prefix}{$demoServiceName}",
                                            "port": {
                                                "number": 8181
                                            }
                                        }
                                    }
                                }
                            ]
                        }
                    }
                ],
                {$ingressClassName}"tls": [
                    {
                        "hosts": [
                            "demo-secure.teknoo.software"
                        ],
                        "secretName": "{$prefix}demo-vault-secret"
                    }
                ]
            }
        }
    ]
}
EOF;

        $this->assertKubernetesManifests($excepted);
    }

    private function assertKubernetesManifests(string $excepted): void
    {
        $expectedArray = json_decode(str_replace('\\', '\\\\', $excepted), true);
        $expectedPretty = json_encode($expectedArray, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

        $json = json_encode($this->manifests, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

        Assert::assertEquals(
            $expectedPretty,
            $json,
        );
    }

    /**
     * A persistent volume shared by two containers of the same pod and by a scheduled job: each pod must declare the
     * volume once in its `spec.volumes`.
     */
    private function expectedManifestsWithSharedVolumes(string $prefix): string
    {
        return <<<"EOF"
{
    "Teknoo\\Kubernetes\\Model\\PersistentVolumeClaim": [
        {
            "metadata": {
                "name": "{$prefix}database-data",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}database-data"
                }
            },
            "spec": {
                "accessModes": [
                    "ReadWriteOnce"
                ],
                "storageClassName": "nfs",
                "resources": {
                    "requests": {
                        "storage": "1Gi"
                    }
                }
            }
        }
    ],
    "Teknoo\\Kubernetes\\Model\\StatefulSet": [
        {
            "metadata": {
                "name": "{$prefix}database-sfset",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}database"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "replicas": 1,
                "serviceName": "{$prefix}database",
                "updateStrategy": {
                    "type": "RollingUpdate",
                    "rollingUpdate": {
                        "partition": 0,
                        "maxUnavailable": null
                    }
                },
                "selector": {
                    "matchLabels": {
                        "name": "{$prefix}database"
                    }
                },
                "template": {
                    "metadata": {
                        "name": "{$prefix}database-pod",
                        "namespace": "behat-test",
                        "labels": {
                            "name": "{$prefix}database",
                            "vname": "{$prefix}database-v1"
                        }
                    },
                    "spec": {
                        "hostAliases": [
                            {
                                "hostnames": [
                                    "mariadb",
                                    "exporter"
                                ],
                                "ip": "127.0.0.1"
                            }
                        ],
                        "containers": [
                            {
                                "name": "mariadb",
                                "image": "registry.hub.docker.com/library/mariadb:11",
                                "imagePullPolicy": "Always",
                                "ports": [
                                    {
                                        "containerPort": 3306
                                    }
                                ],
                                "volumeMounts": [
                                    {
                                        "name": "database-data-volume",
                                        "mountPath": "/var/lib/mysql",
                                        "readOnly": false
                                    }
                                ]
                            },
                            {
                                "name": "exporter",
                                "image": "registry.hub.docker.com/library/exporter:1",
                                "imagePullPolicy": "Always",
                                "volumeMounts": [
                                    {
                                        "name": "database-data-volume",
                                        "mountPath": "/data",
                                        "readOnly": false
                                    }
                                ]
                            }
                        ],
                        "volumes": [
                            {
                                "name": "database-data-volume",
                                "persistentVolumeClaim": {
                                    "claimName": "{$prefix}database-data"
                                }
                            }
                        ]
                    }
                }
            }
        }
    ],
    "Teknoo\\Kubernetes\\Model\\CronJob": [
        {
            "metadata": {
                "name": "{$prefix}backup-dump-cronjob",
                "namespace": "behat-test",
                "labels": {
                    "name": "{$prefix}backup"
                },
                "annotations": {
                    "teknoo.east.paas.version": "v1"
                }
            },
            "spec": {
                "schedule": "17 3 * * *",
                "timeZone": "Europe/Paris",
                "concurrencyPolicy": "Forbid",
                "startingDeadlineSeconds": 300,
                "successfulJobsHistoryLimit": 3,
                "failedJobsHistoryLimit": 1,
                "suspend": false,
                "jobTemplate": {
                    "spec": {
                        "completions": 1,
                        "completionMode": "NonIndexed",
                        "parallelism": 1,
                        "template": {
                            "spec": {
                                "hostAliases": [
                                    {
                                        "hostnames": [
                                            "dump"
                                        ],
                                        "ip": "127.0.0.1"
                                    }
                                ],
                                "containers": [
                                    {
                                        "name": "dump",
                                        "image": "registry.hub.docker.com/library/alpine:3.20",
                                        "imagePullPolicy": "Always",
                                        "volumeMounts": [
                                            {
                                                "name": "database-data-volume",
                                                "mountPath": "/backup/data",
                                                "readOnly": false
                                            }
                                        ]
                                    }
                                ],
                                "restartPolicy": "Never",
                                "volumes": [
                                    {
                                        "name": "database-data-volume",
                                        "persistentVolumeClaim": {
                                            "claimName": "{$prefix}database-data"
                                        }
                                    }
                                ]
                            }
                        },
                        "ttlSecondsAfterFinished": 3600
                    }
                }
            }
        }
    ]
}
EOF;
    }

    /**
     * Replace the per-run, host-dependent working directory ("<sysTmp>/east-paas-compose-<uniqid>") baked
     * into the rendered playbooks by a stable "__WORKDIR__" placeholder so deploy.yml/expose.yml (and the
     * JSON paas_files/paas_certs "src" lists they embed) can be golden-compared.
     */
    private function normalizeComposePlaybook(string $text): string
    {
        return (string) preg_replace(
            '#[^"\s]*/east-paas-compose-[0-9a-f]+\.[0-9a-f]+#',
            '__WORKDIR__',
            $text,
        );
    }

    /**
     * Symfony YAML < 8 dumps an empty mapping as "{  }", 8.x as "{}": both are valid, the golden files keep the
     * compact form so the suite passes whatever the installed Symfony version.
     */
    private function normalizeYamlEmptyMappings(string $yaml): string
    {
        return (string) preg_replace('/\{\s+\}/', '{}', $yaml);
    }

    /**
     * Load the expected Docker Compose artifacts for the current scenario's variant flags, mirroring
     * compareCD()'s use of expectedCD.php for Kubernetes.
     *
     * @return array{dir: string, compose.yaml: string, deploy.yml: string, expose.yml: string, traefik: string, referencedFiles: array<string, string>}
     */
    private function loadExpectedComposeArtifacts(): array
    {
        return (include('expectedCompose.php'))(
            self::$projectPrefix,
            self::$quotasDefined,
            self::$defaultsDefined,
            strtolower(trim((string) preg_replace('#[^A-Za-z0-9-]+#', '', (string) self::$projectName))),
            self::$jobsDefined,
            self::$conditionsDefined,
            self::$ingressProvider,
            self::$exposeShortcutsDefined,
            self::$sharedVolumesDefined,
        );
    }

    #[Then('some docker compose configuration has been created')]
    public function someDockerComposeConfigurationHasBeenCreated(): void
    {
        //The mocked Ansible process captured the artifacts written by the driver into its working directory
        //(mirroring the $this->manifests capture for Kubernetes) instead of running Ansible/Docker.
        Assert::assertNotEmpty(
            $this->composeArtifacts,
            'No Docker Compose artifact has been captured by the mocked Ansible process',
        );
        Assert::assertArrayHasKey(
            'compose.yaml',
            $this->composeArtifacts,
            'The compose.yaml file has not been generated',
        );
        Assert::assertArrayHasKey(
            'deploy.yml',
            $this->composeArtifacts,
            'The deploy Ansible playbook has not been generated',
        );

        $expected = $this->loadExpectedComposeArtifacts();

        //DUMP_COMPOSE=1 regenerates the golden files from the current output (to be reviewed in the diff).
        if (!empty(getenv('DUMP_COMPOSE'))) {
            $this->dumpComposeArtifacts($expected['dir'], 'deploy');
            $expected = $this->loadExpectedComposeArtifacts();
        }

        //Full golden comparison (like the Kubernetes manifests): the generated Compose Specification must
        //match the reviewed expected file byte for byte.
        Assert::assertSame(
            $expected['compose.yaml'],
            $this->normalizeYamlEmptyMappings($this->composeArtifacts['compose.yaml']),
            'The generated compose.yaml does not match the expected golden file',
        );

        //The generated Compose Specification must also be accepted by the real Compose (schema validation:
        //resource keys, quantities, mounts...), when a Docker CLI with the compose plugin is available.
        $this->validateComposeFileWithDocker();

        //The deploy playbook is compared after normalizing the per-run working directory (uniqid) baked into
        //its "src" paths; everything else (vars block, paas_files/paas_reset_volumes/paas_jobs, tasks) is golden.
        Assert::assertSame(
            $expected['deploy.yml'],
            $this->normalizeComposePlaybook($this->composeArtifacts['deploy.yml']),
            'The generated deploy.yml playbook does not match the expected golden file',
        );

        //Every config/secret file referenced by the Compose Specification must match its expected content.
        $actualReferencedFiles = $this->referencedFiles;
        ksort($actualReferencedFiles);
        Assert::assertSame(
            $expected['referencedFiles'],
            $actualReferencedFiles,
            'The referenced config/secret files do not match the expected golden files',
        );

        $this->assertAnsibleRun('deploy');
    }

    /**
     * Regenerate the golden files of the current variant from the captured artifacts (DUMP_COMPOSE=1).
     */
    private function dumpComposeArtifacts(string $dir, string $stage): void
    {
        if ('deploy' === $stage) {
            file_put_contents(
                $dir . '/compose.yaml',
                $this->normalizeYamlEmptyMappings($this->composeArtifacts['compose.yaml']),
            );
            file_put_contents(
                $dir . '/deploy.yml',
                $this->normalizeComposePlaybook($this->composeArtifacts['deploy.yml']),
            );

            $refsDir = $dir . '/refs';
            if (is_dir($refsDir)) {
                $this->removeDirectory($refsDir);
            }

            foreach ($this->referencedFiles as $relative => $content) {
                $path = $refsDir . '/' . $relative;
                if (!is_dir(dirname($path))) {
                    mkdir(dirname($path), 0755, true);
                }

                file_put_contents($path, $content);
            }

            return;
        }

        file_put_contents(
            $dir . '/expose.yml',
            $this->normalizeComposePlaybook($this->composeArtifacts['expose.yml']),
        );
        file_put_contents(
            $dir . '/traefik.yml',
            $this->normalizeYamlEmptyMappings((string) reset($this->traefikArtifacts)),
        );
    }

    private function removeDirectory(string $dir): void
    {
        foreach ((array) scandir($dir) as $entry) {
            if ('.' === $entry || '..' === $entry) {
                continue;
            }

            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);

                continue;
            }

            unlink($path);
        }

        rmdir($dir);
    }

    /**
     * Run `docker compose config` on the generated Compose Specification (with its referenced files) to
     * prove the real Compose accepts it. Skipped when no docker CLI with the compose plugin is available.
     */
    private function validateComposeFileWithDocker(): void
    {
        static $dockerAvailable = null;
        if (null === $dockerAvailable) {
            $probe = new Process(['docker', 'compose', 'version']);
            $probe->run();
            $dockerAvailable = $probe->isSuccessful();
        }

        if (!$dockerAvailable) {
            return;
        }

        $dir = sys_get_temp_dir() . '/east-paas-behat-compose-' . uniqid('', true);
        mkdir($dir, 0700, true);

        try {
            file_put_contents($dir . '/compose.yaml', $this->composeArtifacts['compose.yaml']);
            foreach ($this->referencedFiles as $relative => $content) {
                $path = $dir . '/' . $relative;
                if (!is_dir(dirname($path))) {
                    mkdir(dirname($path), 0700, true);
                }

                file_put_contents($path, $content);
            }

            $process = new Process(
                ['docker', 'compose', '--project-directory', $dir, '-f', $dir . '/compose.yaml', 'config', '-q'],
                $dir,
            );
            $process->run();

            Assert::assertTrue(
                $process->isSuccessful(),
                'The generated compose.yaml is rejected by `docker compose config`: '
                    . $process->getErrorOutput() . $process->getOutput(),
            );
        } finally {
            $this->removeDirectory($dir);
        }
    }

    #[Then('some traefik configuration has been created')]
    public function someTraefikConfigurationHasBeenCreated(): void
    {
        Assert::assertNotEmpty(
            $this->traefikArtifacts,
            'No Traefik dynamic configuration artifact has been captured by the mocked Ansible process',
        );

        //The expose playbook must have been generated to drop the Traefik dynamic file in the watched directory.
        Assert::assertArrayHasKey(
            'expose.yml',
            $this->composeArtifacts,
            'The expose Ansible playbook has not been generated',
        );

        $expected = $this->loadExpectedComposeArtifacts();

        if (!empty(getenv('DUMP_COMPOSE'))) {
            $this->dumpComposeArtifacts($expected['dir'], 'expose');
            $expected = $this->loadExpectedComposeArtifacts();
        }

        //The expose playbook is compared after normalizing the per-run working directory (uniqid) baked into
        //its "src" path; the vars block (paas_certs) and tasks are golden.
        Assert::assertSame(
            $expected['expose.yml'],
            $this->normalizeComposePlaybook($this->composeArtifacts['expose.yml']),
            'The generated expose.yml playbook does not match the expected golden file',
        );

        //Exactly one Traefik dynamic configuration file ("<project>.yml") is produced, and it must match the
        //expected golden file (routers, services, TLS) byte for byte.
        Assert::assertCount(
            1,
            $this->traefikArtifacts,
            'Exactly one Traefik dynamic configuration file is expected',
        );
        Assert::assertSame(
            $expected['traefik'],
            $this->normalizeYamlEmptyMappings((string) reset($this->traefikArtifacts)),
            'The generated Traefik dynamic configuration does not match the expected golden file',
        );

        $this->assertAnsibleRun('expose');
    }

    /**
     * Assert the `ansible-playbook` invocation the real SymfonyProcessRunner built for a stage, plus the
     * inventory and SSH private key the real RunnerFactory produced for it.
     *
     * @throws JsonException
     */
    private function assertAnsibleRun(string $stage): void
    {
        $runs = array_values(
            array_filter(
                $this->ansibleRuns,
                static fn (array $run): bool => $stage . '.yml' === basename((string) $run['command'][1]),
            )
        );

        Assert::assertCount(
            1,
            $runs,
            'Exactly one ansible-playbook invocation is expected for the ' . $stage . ' stage',
        );

        $run = $runs[0];

        Assert::assertSame(
            self::COMPOSE_ANSIBLE_TIMEOUT,
            $run['timeout'],
            'The configured timeout has not been forwarded to the Process factory',
        );

        //The project name is pinned by the playbook golden file, so reading it back from the (already
        //compared) playbook keeps this assertion variant-agnostic while tying both checks together: the
        //value Ansible receives as --extra-vars must be the very one rendered into the playbook.
        Assert::assertSame(
            1,
            preg_match(
                '#^\s*paas_project:\s*"([^"]+)"#m',
                $this->composeArtifacts[$stage . '.yml'],
                $matches,
            ),
            'The ' . $stage . ' playbook does not declare a paas_project var',
        );

        Assert::assertSame(
            [
                'ansible-playbook',
                '__WORKDIR__/' . $stage . '.yml',
                '--inventory',
                '__WORKDIR__/inventory.ini',
                '--extra-vars',
                json_encode(['paas_project' => $matches[1]], JSON_THROW_ON_ERROR),
                '--user',
                self::COMPOSE_SSH_USER,
                '--private-key',
                '/' . self::COMPOSE_KEY_FILE,
            ],
            array_map(
                fn (string $argument): string => $this->normalizeComposePlaybook($argument),
                $run['command'],
            ),
            'The ansible-playbook command line built for the ' . $stage . ' stage is not the expected one',
        );

        //The single-host inventory built from the cluster address "ssh://deployer@docker-host.behat.test:22".
        Assert::assertSame(
            "[docker_host]\n"
            . self::COMPOSE_SSH_HOST . ' ansible_host=' . self::COMPOSE_SSH_HOST . " ansible_port=22\n",
            $this->ansibleInventories[$stage] ?? null,
            'The rendered Ansible inventory is not the expected one',
        );

        //The private key of the ClusterCredentials must have been materialized in the workspace, at the path
        //passed to --private-key above, for this stage.
        Assert::assertSame(
            self::COMPOSE_SSH_PRIVATE_KEY,
            $this->ansibleKeyFileContents[$stage] ?? null,
            'The SSH private key has not been materialized from the cluster credentials',
        );

        //The worker is a long-lived process: the private key, and its directory, must not survive the run, even if
        //the RunnerFactory, a shared service, is still alive.
        Assert::assertFalse(
            $this->composeWorkspaceFilesystem?->directoryExists(self::COMPOSE_CREDENTIALS_DIR) ?? true,
            'The SSH private key must be removed once the playbook has run',
        );

        //Neither the per-run working directories (secrets, TLS keys, inventory) must survive the runs
        Assert::assertSame(
            [],
            $this->composeWorkspaceFilesystem?->listContents('', false)->toArray(),
            'Nothing must be left in the worker workspace once the playbooks have run',
        );
    }

    #[When('I export the job :jobId with :group data')]
    public function iExportTheJobWithData(string $jobId, string $group): void
    {
        $sr = $this->sfContainer->get('external_serializer');
        $job = $this->repositories[Job::class]->findOneBy(['id' => $jobId]);

        $this->jobJsonExported = $sr->serialize($job, 'json', ['groups' => [$group]]);
    }

    #[Then('I must obtain a :described job')]
    public function iMustObtainAJob($described): void
    {
        Assert::assertStringEqualsFile(
            match ($described) {
                'full described' => __DIR__ . '/json/job_full.json',
                'full described with quotas' => __DIR__ . '/json/job_full_quota.json',
                'desensitized described' => __DIR__ . '/json/job_desensitized.json',
                'digest described' => __DIR__ . '/json/job_digest.json',
            },
            $this->jobJsonExported,
        );
    }
}
