<?php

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

declare(strict_types=1);

namespace Teknoo\East\Paas\Infrastructures\Kubernetes\Transcriber;

use Teknoo\East\Paas\Compilation\CompiledDeployment\Image\Image;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Pod;
use Teknoo\East\Paas\Compilation\CompiledDeployment\UpgradeStrategy;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Value\DefaultsBag;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Volume\Volume;
use Teknoo\East\Paas\Contracts\Compilation\CompiledDeploymentInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Contracts\Transcriber\DeploymentInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Contracts\Transcriber\TranscriberInterface;
use Teknoo\Kubernetes\Client as KubernetesClient;
use Teknoo\Kubernetes\Model\StatefulSet;
use Teknoo\Kubernetes\Repository\Repository;
use Teknoo\Recipe\Promise\PromiseInterface;
use Throwable;

use function max;
use function substr;
use function version_compare;

/**
 * "Stateful Sets transcriber" to translate CompiledDeployment's pods and containers to Kubernetes ReplicationsSet
 * manifest.
 *
 * @copyright   Copyright (c) EIRL Richard Déloge (https://deloge.io - richard@deloge.io)
 * @copyright   Copyright (c) SASU Teknoo Software (https://teknoo.software - contact@teknoo.software)
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */
class StatefulSetsTranscriber implements DeploymentInterface
{
    use CommonTrait;
    use PodsTranscriberTrait;

    private const string NAME_SUFFIX = '-sfset';

    private const string POD_SUFFIX = '-pod';

    private const string VOLUME_SUFFIX = '-volume';

    private const string SECRET_SUFFIX = '-secret';

    private const string MAP_SUFFIX = '-map';

    /**
     * Kubernetes limits the name of a StatefulSet to 52 characters: the controller writes on each of its pods the
     * label `controller-revision-hash`, limited to 63 characters, with the name followed by a dash and a hash of up
     * to 10 characters.
     */
    private const int MAX_NAME_LENGTH = 52;


    /**
     * @param array<string, array<string, Image>>|Image[][] $images
     * @param array<string, Volume> $volumes
     * @return array<string, mixed>
     */
    protected static function writeSpec(
        string $name,
        Pod $pod,
        array $images,
        array $volumes,
        string $namespace,
        int $version,
        callable $prefixer,
        string $requireLabel,
        DefaultsBag $defaultsBag,
        string $versionLevel,
    ): array {
        //Available from Kubernetes 1.37, which refuses 0
        $maxUnavailable = null;
        if (version_compare($versionLevel, '1.37', '>=') && 0 < $pod->getMaxUnavailablePods()) {
            $maxUnavailable = $pod->getMaxUnavailablePods();
        }

        $specs = static::commonSpecWriting(
            name: $name,
            pod: $pod,
            images: $images,
            volumes: $volumes,
            namespace: $namespace,
            version: $version,
            prefixer: $prefixer,
            requireLabel: $requireLabel,
            strategyKey: 'updateStrategy',
            //Kubernetes merges an update with the previous manifest: null erases the previous value
            updateStrategy: static fn (): array => match ($pod->getUpgradeStrategy()) {
                UpgradeStrategy::RollingUpgrade => [
                    'type' => 'RollingUpdate',
                    'rollingUpdate' => [
                        //Only the pods from this rank are upgraded
                        'partition' => max(0, $pod->getReplicas() - $pod->getMaxUpgradingPods()),
                        'maxUnavailable' => $maxUnavailable,
                    ],
                ],
                UpgradeStrategy::Recreate => [
                    'type' => 'OnDelete',
                    'rollingUpdate' => null,
                ],
                UpgradeStrategy::OnDelete => [
                    'type' => 'OnDelete',
                    'rollingUpdate' => null,
                ],
            },
            addServiceName: true,
            defaultsBag: $defaultsBag,
            versionLevel: $versionLevel,
        );

        //Only the name of the StatefulSet is bounded: its labels, its selectors and its `serviceName` are computed
        //from the full name, to find the previous StatefulSet and its pods, and to stay governed by its Service
        $specs['metadata']['name'] = self::boundName($name, self::NAME_SUFFIX, self::MAX_NAME_LENGTH)
            . self::NAME_SUFFIX;

        return $specs;
    }

    /**
     * @param array<string, array<string, Image>>|Image[][] $images
     * @param array<string, Volume> $volumes
     */
    private static function convertToStatefullSets(
        string $name,
        Pod $pod,
        array $images,
        array $volumes,
        string $namespace,
        int $version,
        callable $prefixer,
        string $requireLabel,
        DefaultsBag $defaultsBag,
        string $versionLevel,
    ): StatefulSet {
        return new StatefulSet(
            static::writeSpec(
                name: $name,
                pod: $pod,
                images: $images,
                volumes: $volumes,
                namespace: $namespace,
                version: $version,
                prefixer: $prefixer,
                requireLabel: $requireLabel,
                defaultsBag: $defaultsBag,
                versionLevel: $versionLevel,
            )
        );
    }

    public function transcribe(
        CompiledDeploymentInterface $compiledDeployment,
        KubernetesClient $client,
        PromiseInterface $promise,
        DefaultsBag $defaultsBag,
        string $namespace,
        bool $useHierarchicalNamespaces,
    ): TranscriberInterface {
        $requireLabel = $this->requireLabel;
        $versionLevel = $this->validateKubernetesVersionLevel($client);
        $compiledDeployment->foreachPod(
            static function (
                Pod $pod,
                array $images,
                array $volumes,
                string $prefix,
            ) use (
                $client,
                $namespace,
                $promise,
                $requireLabel,
                $defaultsBag,
                $versionLevel,
            ): void {
                if ($pod->isStateless()) {
                    return;
                }

                $prefixer = self::createPrefixer($prefix);
                try {
                    if (!empty($namespace)) {
                        $client->setNamespace($namespace);
                    }

                    $name = $prefixer($pod->getName());
                    $sfsRepository = $client->statefulsets();

                    $previousStatefulSet = null;
                    $oldVersion = 0;
                    $version = self::getVersion($name, $sfsRepository, $oldVersion, $previousStatefulSet);
                } catch (Throwable $error) {
                    $promise->fail($error);

                    return;
                }

                /** @var array<array<Image>> $images */
                /** @var array<string, Volume> $volumes */
                $kubeSet = self::convertToStatefullSets(
                    name: $name,
                    pod: $pod,
                    images: $images,
                    volumes: $volumes,
                    namespace: $namespace,
                    version: $version,
                    prefixer: $prefixer,
                    requireLabel:$requireLabel,
                    defaultsBag: $defaultsBag,
                    versionLevel: $versionLevel,
                );

                try {
                    $result = $sfsRepository->apply($kubeSet);

                    $result = self::cleanResult($result);

                    if (
                        null !== $previousStatefulSet
                        && UpgradeStrategy::Recreate === $pod->getUpgradeStrategy()
                    ) {
                        //If upgrade strategy is recreate, not natively available in kubernetes, we will delete current
                        //pods
                        /** @var Repository<StatefulSet> $pods */
                        $pods = $client->pods();
                        $labelSelector = ['vname' => self::boundLabel($name . '-v' . $oldVersion)];
                        foreach ($pods->setLabelSelector($labelSelector)->find() as $podModel) {
                            $pods->delete($podModel);
                        }
                    }

                    $promise->success($result);
                } catch (Throwable $throwable) {
                    $promise->fail($throwable);
                }
            }
        );

        return $this;
    }
}
