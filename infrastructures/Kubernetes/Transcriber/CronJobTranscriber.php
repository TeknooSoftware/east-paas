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

use Teknoo\East\Foundation\Time\SleepServiceInterface;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Image\Image;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Job;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Job\ConcurrencyPolicy;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Job\Planning;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Job\ScheduleOptions;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Pod;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Value\DefaultsBag;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Volume\Volume;
use Teknoo\East\Paas\Contracts\Compilation\CompiledDeploymentInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Contracts\Transcriber\DeploymentInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Contracts\Transcriber\TranscriberInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Exception\DeletionTimeoutException;
use Teknoo\Kubernetes\Client as KubernetesClient;
use Teknoo\Kubernetes\Model\CronJob;
use Teknoo\Kubernetes\Model\DeleteOptions;
use Teknoo\Kubernetes\Repository\Repository;
use Teknoo\Recipe\Promise\PromiseInterface;
use Throwable;

/**
 * "Deployment transcriber" to translate CompiledDeployment's scheduled job to Kubernetes Cronjob manifest.
 *
 * @copyright   Copyright (c) EIRL Richard Déloge (https://deloge.io - richard@deloge.io)
 * @copyright   Copyright (c) SASU Teknoo Software (https://teknoo.software - contact@teknoo.software)
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */
class CronJobTranscriber implements DeploymentInterface
{
    use JobTranscriberTrait;

    private const string NAME_SUFFIX = '-cronjob';

    private const string POD_SUFFIX = '-pod-cronjob';

    /**
     * Kubernetes limits the name of a CronJob to 52 characters: the controller appends 11 characters to the name of
     * each Job it creates.
     */
    private const int MAX_NAME_LENGTH = 52;

    private const int DELETION_CHECK_INTERVAL = 2;

    private const int DELETION_MAX_CHECKS = 15;

    private ?SleepServiceInterface $sleepService = null;

    public function setSleepService(SleepServiceInterface $sleepService): self
    {
        $this->sleepService = $sleepService;

        return $this;
    }

    /**
     * With the policy `Orphan`, Kubernetes deletes the CronJob only after the release of its Jobs. A CronJob applied
     * before would update the one being deleted, and would be lost.
     *
     * @param Repository<CronJob> $repository
     */
    private static function waitForDeletion(
        Repository $repository,
        string $name,
        ?SleepServiceInterface $sleepService,
    ): void {
        if (null === $sleepService) {
            return;
        }

        for ($check = 0; $check < self::DELETION_MAX_CHECKS; ++$check) {
            $sleepService->wait(self::DELETION_CHECK_INTERVAL);

            if (!$repository->exists($name)) {
                return;
            }
        }

        $seconds = self::DELETION_MAX_CHECKS * self::DELETION_CHECK_INTERVAL;
        throw new DeletionTimeoutException(
            "The previous CronJob $name is still not deleted after $seconds seconds"
        );
    }

    /**
     * Only options defined in the job are written, the others keep the Kubernetes's default behavior
     *
     * @return array<string, string|int|bool>
     */
    private static function convertScheduleOptions(?ScheduleOptions $options): array
    {
        if (null === $options) {
            return [];
        }

        $spec = [];
        if (null !== $options->timeZone) {
            $spec['timeZone'] = $options->timeZone;
        }

        if (null !== $options->concurrency) {
            $spec['concurrencyPolicy'] = match ($options->concurrency) {
                ConcurrencyPolicy::Allow => 'Allow',
                ConcurrencyPolicy::Forbid => 'Forbid',
                ConcurrencyPolicy::Replace => 'Replace',
            };
        }

        if (null !== $options->startingDeadline) {
            $spec['startingDeadlineSeconds'] = $options->startingDeadline;
        }

        if (null !== $options->successfulHistory) {
            $spec['successfulJobsHistoryLimit'] = $options->successfulHistory;
        }

        if (null !== $options->failedHistory) {
            $spec['failedJobsHistoryLimit'] = $options->failedHistory;
        }

        if (null !== $options->suspend) {
            $spec['suspend'] = $options->suspend;
        }

        return $spec;
    }

    /**
     * @param array<string, array<string, Image>>|Image[][] $images
     * @param array<string, Volume> $volumes
     * @return array<string, mixed>
     */
    protected static function writeCronJobSpec(
        string $name,
        Job $job,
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
        $specs = [
            'metadata' => [
                'name' => $name . self::NAME_SUFFIX,
                'namespace' => $namespace,
                'labels' => [
                    'name' => self::boundLabel($prefixer($job->getName())),
                ],
                'annotations' => [
                    'teknoo.east.paas.version' => 'v' . $version,
                ],
            ],
            'spec' => [
                'schedule' => $job->getPlanningSchedule(),
                ...self::convertScheduleOptions($job->getScheduleOptions()),
                'jobTemplate' => self::writeJobSpec(
                    job: $job,
                    pod: $pod,
                    images: $images,
                    volumes: $volumes,
                    prefixer: $prefixer,
                    requireLabel: $requireLabel,
                    defaultsBag: $defaultsBag,
                    versionLevel: $versionLevel,
                )
            ],
        ];

        unset($specs['spec']['jobTemplate']['metadata']);

        return $specs;
    }

    /**
     * @param array<string, array<string, Image>>|Image[][] $images
     * @param array<string, Volume> $volumes
     */
    private static function convertToCronJob(
        string $name,
        Job $job,
        Pod $pod,
        array $images,
        array $volumes,
        string $namespace,
        int $version,
        callable $prefixer,
        string $requireLabel,
        DefaultsBag $defaultsBag,
        string $versionLevel,
    ): CronJob {
        return new CronJob(
            static::writeCronJobSpec(
                name: $name,
                job: $job,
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
        $sleepService = $this->sleepService;

        $compiledDeployment->foreachJob(
            static function (
                Job $job,
                array $images,
                array $volumes,
                string $prefix,
            ) use (
                $client,
                $namespace,
                $promise,
                $requireLabel,
                $defaultsBag,
                $sleepService,
                $versionLevel,
            ): void {
                if ($job->getPlanning() !== Planning::Scheduled) {
                    return;
                }

                $prefixer = self::createPrefixer($prefix);
                $resultsSet = [];
                try {
                    if (!empty($namespace)) {
                        $client->setNamespace($namespace);
                    }

                    foreach ($job->getPods() as $pod) {
                        $name = self::boundName(
                            $prefixer($job->getName() . '-' . $pod->getName()),
                            self::NAME_SUFFIX,
                            self::MAX_NAME_LENGTH,
                        );
                        /** @var Repository<CronJob> $dRepository */
                        $dRepository = $client->cronJobs();

                        $previousJob = null;
                        $oldVersion = 0;
                        $version = self::getVersion(
                            name: $name,
                            repository: $dRepository,
                            oldVersion: $oldVersion,
                            previousManifest: $previousJob,
                            objectName: $name . self::NAME_SUFFIX,
                        );

                        /** @var array<array<Image>> $images */
                        /** @var array<string, Volume> $volumes */
                        $kubeSet = self::convertToCronJob(
                            name: $name,
                            job: $job,
                            pod: $pod,
                            images: $images,
                            volumes: $volumes,
                            namespace: $namespace,
                            version: $version,
                            prefixer: $prefixer,
                            requireLabel: $requireLabel,
                            defaultsBag: $defaultsBag,
                            versionLevel: $versionLevel,
                        );

                        $cronJobName = $kubeSet->getMetadata('name') ?? $name . self::NAME_SUFFIX;
                        if ($dRepository->exists($cronJobName)) {
                            //Jobs already created by the previous CronJob are kept, to let them finish
                            $dRepository->delete(
                                $kubeSet,
                                new DeleteOptions([
                                    'propagationPolicy' => 'Orphan',
                                    'gracePeriodSeconds' => 0,
                                ])
                            );

                            self::waitForDeletion($dRepository, $cronJobName, $sleepService);
                        }

                        $result = $dRepository->apply($kubeSet);

                        $resultsSet[] = self::cleanResult($result);
                    }

                    $promise->success($resultsSet);
                } catch (Throwable $throwable) {
                    $promise->fail($throwable);
                }
            }
        );

        return $this;
    }
}
