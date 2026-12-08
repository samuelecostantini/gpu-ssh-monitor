<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Native\Mobile\Concerns\PlatformFileOperations;
use Native\Mobile\Concerns\RunsAndroid;

/**
 * Builds the debug APK without a connected device.
 *
 * `native:run android` requires a device target because it installs and
 * launches the app afterwards. This command runs the same preparation and
 * Gradle steps and stops at the APK, for manual installs or CI.
 */
class BuildDebugApk extends Command
{
    use PlatformFileOperations;
    use RunsAndroid;

    protected $signature = 'native:build-debug-apk
        {--fresh : Run every build step, even ones whose inputs are unchanged}';

    protected $description = 'Build the debug APK (no device required)';

    public function handle(): int
    {
        if (! $this->validateBuildEnvironment()) {
            return self::FAILURE;
        }

        // logToFile() writes relatively; make it absolute and start fresh.
        $this->androidLogPath = base_path($this->androidLogPath);
        file_put_contents($this->androidLogPath, '');

        // Same flags as `native:run android --build=debug`: no Gradle cache
        // clean, dev dependencies included in the bundle.
        $this->prepareAndroidBuild(
            cleanCache: false,
            excludeDevDependencies: false,
            reuseUnchanged: ! $this->option('fresh'),
        );

        if (! $this->compileAndroidPlugins()) {
            $this->components->error('Android plugin compilation failed. See '.$this->androidLogPath);

            return self::FAILURE;
        }

        $androidPath = base_path('nativephp/android');
        $gradlew = $androidPath.DIRECTORY_SEPARATOR.'gradlew';

        if (! is_executable($gradlew)) {
            chmod($gradlew, 0755);
        }

        $this->components->info('Running Gradle assembleDebug…');

        // passthru streams Gradle's output; Process::run() would swallow it
        // during a build that can take 15+ minutes on a cold cache.
        passthru('cd '.escapeshellarg($androidPath).' && ./gradlew assembleDebug', $exitCode);

        if ($exitCode !== 0) {
            $this->components->error('Gradle build failed.');

            return self::FAILURE;
        }

        $apk = $androidPath.'/app/build/outputs/apk/debug/app-debug.apk';

        $this->components->info(sprintf(
            'APK ready: %s (%.1f MB)',
            $apk,
            filesize($apk) / 1024 / 1024,
        ));

        return self::SUCCESS;
    }
}
