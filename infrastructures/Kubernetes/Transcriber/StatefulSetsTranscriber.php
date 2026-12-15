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
use Teknoo\Kubernetes\Model\Model;
use Teknoo\Kubernetes\Model\StatefulSet;
use Teknoo\Kubernetes\Repository\Repository;
use Teknoo\Recipe\Promise\PromiseInterface;
use Throwable;

use function substr;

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
     * A StatefulSet has no `maxSurge`, and Kubernetes refuses a `maxUnavailable` equal to 0: without it, pods are
     * replaced one by one.
     *
     * @return array<string, string|array<string, int>>
     */
    private static function writeRollingUpdate(Pod $pod, string $versionLevel): array
    {
        $strategy = ['type' => 'RollingUpdate'];

        if (0 < $pod->getMaxUnavailablePods() && self::supportsStatefulSetMaxUnavailable($versionLevel)) {
            $strategy['rollingUpdate'] = ['maxUnavailable' => $pod->getMaxUnavailablePods()];
        }

        return $strategy;
    }

    /**
     * An existing StatefulSet is merged by Kubernetes with the new manifest: options of the previous strategy not
     * redefined are kept, and `rollingUpdate` is refused with the type `OnDelete`. They are erased with a null value.
     */
    private static function erasePreviousStrategy(Model $kubeSet): Model
    {
        return $kubeSet->updateModel(
            static function (array $attributes): array {
                if ('RollingUpdate' === $attributes['spec']['updateStrategy']['type']) {
                    $attributes['spec']['updateStrategy']['rollingUpdate']['maxUnavailable'] ??= null;
                } else {
                    $attributes['spec']['updateStrategy']['rollingUpdate'] = null;
                }

                return $attributes;
            }
        );
    }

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
        $specs = static::commonSpecWriting(
            name: $name,
            pod: $pod,
            images: $images,
            volumes: $volumes,
            namespace: $namespace,
            version: $version,
            prefixer: $prefixer,
            requireLabel: $requireLabel,
            updateStrategy: fn (): array => match ($pod->getUpgradeStrategy()) {
                UpgradeStrategy::RollingUpgrade => self::writeRollingUpdate($pod, $versionLevel),
                UpgradeStrategy::Recreate => [
                    'type' => 'OnDelete',
                ],
                UpgradeStrategy::OnDelete => [
                    'type' => 'OnDelete',
                ],
            },
            addServiceName: true,
            defaultsBag: $defaultsBag,
            versionLevel: $versionLevel,
            strategyKey: 'updateStrategy',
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

                if (null !== $previousStatefulSet) {
                    $kubeSet = self::erasePreviousStrategy($kubeSet);
                }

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
