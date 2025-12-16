<?php

declare(strict_types=1);

namespace Drupal\marvin_frontend;

use Drupal\marvin\CommandEvent as BaseCommandEvent;
use Robo\Collection\CallableTask;
use Robo\Collection\CollectionBuilder;
use Robo\State\Data as RoboState;
use Symfony\Component\Filesystem\Path;

/**
 * @todo Individual service.
 *
 * @property \Symfony\Component\Filesystem\Filesystem $fs
 * @property \Drupal\marvin\ProcessFactoryInterface $processFactory
 */
trait FrontendCommandTrait {

  /**
   * @return array<string, marvin-task-definition>
   */
  protected function getTaskDefsBuildFrontend(
    BaseCommandEvent $event,
    string $workingDirectory,
  ): array {
    $taskDefs = [];

    $taskDefs['Find-DirsWithPackageJson.marvin_frontend_product'] = [
      'weight' => -950,
      'description' => 'Finds directories with "package.json" file.',
      'task' => $this
        ->taskGitListFiles()
        ->setWorkingDirectory($workingDirectory)
        ->setPaths([
          'package.json',
          '**/package.json',
        ])
        ->setAssetNamePrefix('package.json.'),
    ];

    $taskDefs['Convert-PackageJsonToFrontendDir.marvin_frontend_product'] = [
      'weight' => -949,
      'description' => 'Converts "package.json" file path into a frontend directory info.',
      'task' => new CallableTask(
        function(RoboState $state): int {
          if (!isset($state['frontendDirs'])) {
            $state['frontendDirs'] = [];
          }

          /** @var \Sweetchuck\Robo\Git\ListFilesItem $item */
          foreach ($state['package.json.files'] as $item) {
            $dir = dirname($item->fileName);
            $state['frontendDirs'][$dir] = $this->getFrontendDirMeta($item->fileName);
          }

          return 0;
        },
        $event->collectionBuilder,
      ),
    ];

    $taskInvokeLint = $this->taskForEach();
    $taskInvokeLint
      ->iterationMessage('Frontend lint: {key}')
      ->deferTaskConfiguration('setIterable', 'frontendDirs')
      ->withBuilder(function(
        CollectionBuilder $builder,
        string $key,
        $frontendDir,
      ) use ($taskInvokeLint, $event): void {
        if (!is_array($frontendDir)) {
          // Robo tries to figure out how many subtasks will be here.
          $builder->addCode(function (): int {
            return 0;
          });
        }

        $envVars = [
          'APP_GIT_HOOK_NAME' => (string) $event->gitHookName,
        ];

        $pmInstallCommand = $this->getPmInstallCommand($frontendDir);
        if ($pmInstallCommand !== NULL) {
          $builder
            ->addTask(
              $this
                ->taskExec($pmInstallCommand)
                ->dir($frontendDir['dir'])
                ->env($envVars)
            );
        }

        // @todo Fallback to "lint" task.
        $gulpTasks = $this->getGulpTasks($frontendDir);
        if (isset($gulpTasks['marvin:build'])) {
          $command = sprintf(
            '%s %s %s',
            escapeshellcmd($frontendDir['nodeExecutable']),
            escapeshellarg('./node_modules/.bin/gulp'),
            escapeshellarg('marvin:build'),
          );

          $builder
            ->addTask(
              $this
                ->taskExec($command)
                ->dir($frontendDir['dir'])
                ->env($envVars)
            );

          return;
        }

        // @todo Fallback to "lint" task.
        $gruntTasks = $this->getGruntTasks($frontendDir);
        if (isset($gruntTasks['marvin:build'])) {
          $command = sprintf(
            '%s %s %s',
            escapeshellcmd($frontendDir['nodeExecutable']),
            escapeshellarg('./node_modules/.bin/grunt'),
            escapeshellarg('marvin:build'),
          );

          $builder
            ->addTask(
              $this
                ->taskExec($command)
                ->dir($frontendDir['dir'])
                ->env($envVars)
            );

          return;
        }

        // @todo Fallback to "lint" task.
        if (isset($frontendDir['package']['scripts']['marvin:build'])) {
          $packageManager = $frontendDir['packageManager'];
          $pmExecutable = $packageManager === 'yarn'
            ? $frontendDir['yarnExecutable']
            : $frontendDir['npmExecutable'];

          $cmdPattern = '';
          $cmdArgs = [];
          if (str_contains($pmExecutable, '/')) {
            $cmdPattern .= '%s ';
            $cmdArgs[] = escapeshellarg($frontendDir['nodeExecutable']);
          }

          $cmdPattern .= '%s run %s';
          $cmdArgs[] = escapeshellarg($pmExecutable);
          $cmdArgs[] = escapeshellarg('marvin:build');

          $command = vsprintf($cmdPattern, $cmdArgs);
          $builder
            ->addTask(
              $this
                ->taskExec($command)
                ->dir($frontendDir['dir'])
                ->env($envVars)
            );

          return;
        }

        $builder->addCode(function () use ($frontendDir): int {
          $this->logger->warning(
            'No build task found for "{dir}".',
            [
              'dir' => $frontendDir['dir'],
            ],
          );

          return 0;
        });
      });

    $taskDefs['Invoke-FrontendBuild.marvin_frontend_product'] = [
      'weight' => 50,
      'description' => 'Runs "lint" command.',
      'task' => $taskInvokeLint,
    ];

    return $taskDefs;
  }

  /**
   * @return array<string, marvin-task-definition>
   */
  protected function getTaskDefsLintFrontend(
    BaseCommandEvent $event,
    string $workingDirectory,
  ): array {
    $taskDefs = [];

    $taskDefs['Find-DirsWithPackageJson.marvin_frontend_product'] = [
      'weight' => -950,
      'description' => 'Finds directories with "package.json" file.',
      'task' => $this
        ->taskGitListFiles()
        ->setWorkingDirectory($workingDirectory)
        ->setPaths([
          'package.json',
          '**/package.json',
        ])
        ->setAssetNamePrefix('package.json.'),
    ];

    $taskDefs['Convert-PackageJsonToFrontendDir.marvin_frontend_product'] = [
      'weight' => -949,
      'description' => 'Converts "package.json" file path into a frontend directory info.',
      'task' => new CallableTask(
        function(RoboState $state): int {
          if (!isset($state['frontendDirs'])) {
            $state['frontendDirs'] = [];
          }

          /** @var \Sweetchuck\Robo\Git\ListFilesItem $item */
          foreach ($state['package.json.files'] as $item) {
            $dir = dirname($item->fileName);
            $state['frontendDirs'][$dir] = $this->getFrontendDirMeta($item->fileName);
          }

          return 0;
        },
        $event->collectionBuilder,
      ),
    ];

    $taskInvokeLint = $this->taskForEach();
    $taskInvokeLint
      ->iterationMessage('Frontend lint: {key}')
      ->deferTaskConfiguration('setIterable', 'frontendDirs')
      ->withBuilder(function(
        CollectionBuilder $builder,
        string $key,
        $frontendDir,
      ) use ($taskInvokeLint, $event): void {
        if (!is_array($frontendDir)) {
          // Robo tries to figure out how many subtasks will be here.
          $builder->addCode(function (): int {
            return 0;
          });
        }

        $envVars = [
          'APP_GIT_HOOK_NAME' => (string) $event->gitHookName,
        ];

        // @todo Fallback to "lint" task.
        $gulpTasks = $this->getGulpTasks($frontendDir);
        if (isset($gulpTasks['marvin:lint'])) {
          $command = sprintf(
            '%s %s %s',
            escapeshellcmd($frontendDir['nodeExecutable']),
            escapeshellarg('./node_modules/.bin/gulp'),
            escapeshellarg('marvin:lint'),
          );

          $builder
            ->addTask(
              $this
                ->taskExec($command)
                ->dir($frontendDir['dir'])
                ->env($envVars)
            );

          return;
        }

        // @todo Fallback to "lint" task.
        $gruntTasks = $this->getGruntTasks($frontendDir);
        if (isset($gruntTasks['marvin:lint'])) {
          $command = sprintf(
            '%s %s %s',
            escapeshellcmd($frontendDir['nodeExecutable']),
            escapeshellarg('./node_modules/.bin/grunt'),
            escapeshellarg('marvin:lint'),
          );

          $builder
            ->addTask(
              $this
                ->taskExec($command)
                ->dir($frontendDir['dir'])
                ->env($envVars)
            );

          return;
        }

        // @todo Fallback to "lint" task.
        if (isset($frontendDir['package']['scripts']['marvin:lint'])) {
          $packageManager = $frontendDir['packageManager'];
          $pmExecutable = $packageManager === 'yarn'
            ? $frontendDir['yarnExecutable']
            : $frontendDir['npmExecutable'];

          $cmdPattern = '';
          $cmdArgs = [];
          if (str_contains($pmExecutable, '/')) {
            $cmdPattern .= '%s ';
            $cmdArgs[] = escapeshellarg($frontendDir['nodeExecutable']);
          }

          $cmdPattern .= '%s run %s';
          $cmdArgs[] = escapeshellarg($pmExecutable);
          $cmdArgs[] = escapeshellarg('marvin:lint');

          $command = vsprintf($cmdPattern, $cmdArgs);
          $builder
            ->addTask(
              $this
                ->taskExec($command)
                ->dir($frontendDir['dir'])
                ->env($envVars)
            );

          return;
        }

        $builder->addCode(function () use ($frontendDir): int {
          $this->logger->warning(
            'No lint task found for "{dir}".',
            [
              'dir' => $frontendDir['dir'],
            ],
          );

          return 0;
        });
      });

    $taskDefs['Invoke-FrontendLint.marvin_frontend_product'] = [
      'weight' => 50,
      'description' => 'Runs "lint" command.',
      'task' => $taskInvokeLint,
    ];

    return $taskDefs;
  }

  /**
   * @param string $filePath
   *   Usually path to "./package.json".
   */
  protected function getFrontendDirMeta(string $filePath): array {
    $dir = dirname($filePath);

    return [
      'dir' => $dir,
      'requiredNodeVersion' => $this->fs->exists("$dir/.nvmrc")
        ? trim($this->fs->readFile("$dir/.nvmrc"))
        : NULL,
      'packageManager' => $this->fs->exists("$dir/yarn.lock")
        ? 'yarn'
        : 'npm',
      // @todo Detection with NVM.
      // @todo Implement support for "pnpm".
      'nodeExecutable' => 'node',
      'yarnExecutable' => 'yarn',
      'npmExecutable' => 'npm',
      'package' => json_decode($this->fs->readFile($filePath), TRUE),
    ];
  }

  protected function getGulpTasks(array $frontendDir): ?array {
    if (!$this->fs->exists(Path::join($frontendDir['dir'], 'gulpfile.js'))) {
      return NULL;
    }

    $command = [
      $frontendDir['nodeExecutable'],
      './node_modules/.bin/gulp',
      '--no-color',
      '--tasks-json',
    ];
    $process = $this->processFactory->createProcess(
      $command,
      $frontendDir['dir'],
    );
    $exitCode = $process->run();
    if ($exitCode !== 0) {
      return NULL;
    }

    $data = json_decode($process->getOutput(), TRUE);
    $tasks = [];
    foreach ($data['nodes'] ?? [] as $node) {
      $tasks[$node['label']] = $node;
    }

    return $tasks;
  }

  protected function getGruntTasks(array $frontendDir): ?array {
    if (!$this->fs->exists(Path::join($frontendDir['dir'], 'Gruntfile.js'))) {
      return NULL;
    }

    $command = [
      $frontendDir['nodeExecutable'],
      './node_modules/.bin/grunt',
      '--no-color',
      '--help',
    ];
    $process = $this->processFactory->createProcess($command, $frontendDir['dir']);
    $exitCode = $process->run();
    if ($exitCode !== 0) {
      return NULL;
    }

    $stdOutput = $process->getOutput();
    $lines = explode("\n", $stdOutput);
    $index = array_search('Available tasks', $lines);
    if ($index === FALSE) {
      return NULL;
    }

    $lines = array_slice($lines, $index + 1);
    if (empty($lines) || $lines[0] === '(no tasks found)') {
      return NULL;
    }

    $emptyLineIndex = array_search('', $lines);
    if ($emptyLineIndex !== FALSE) {
      $lines = array_slice($lines, 0, $emptyLineIndex);
    }

    $matches = [];
    preg_match('/\S {2}\S/u', $lines[0], $matches, \PREG_OFFSET_CAPTURE);
    if (empty($matches[0][1])) {
      return NULL;
    }

    $firstColumnWidth = $matches[0][1] + 1;
    $taskName = NULL;
    $tasks = [];
    foreach ($lines as $line) {
      $firstColumn = trim(mb_substr($line, 0, $firstColumnWidth));
      if ($firstColumn !== '') {
        $taskName = $firstColumn;
      }

      $description = trim(mb_substr($line, $firstColumnWidth));

      $tasks[$taskName]['name'] = $taskName;
      $tasks[$taskName]['description'][] = $description;
    }

    foreach ($tasks as &$task) {
      $task['description'] = implode("\n", $task['description']);
    }

    return $tasks;
  }

  protected function getPmInstallCommand(array $frontendDir): ?string {
    $packageManager = $frontendDir['packageManager'];
    $pmExecutable = $packageManager === 'yarn'
      ? $frontendDir['yarnExecutable']
      : $frontendDir['npmExecutable'];

    $cmdPattern = '';
    $cmdArgs = [];
    if (str_contains($pmExecutable, '/')) {
      $cmdPattern .= '%s ';
      $cmdArgs[] = escapeshellarg($frontendDir['nodeExecutable']);
    }

    if ($frontendDir['packageManager'] === 'yarn') {
      $cmdPattern .= '%s install --frozen-lockfile';
      $cmdArgs[] = escapeshellarg($pmExecutable);

      return vsprintf($cmdPattern, $cmdArgs);
    }

    if ($frontendDir['packageManager'] === 'npm') {
      $cmdPattern .= '%s install';
      $cmdArgs[] = escapeshellarg($pmExecutable);

      return vsprintf($cmdPattern, $cmdArgs);
    }

    return NULL;
  }

}
