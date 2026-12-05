<?php

/*
 * Runs the SDK in a fresh PHP with every deprecation, notice and warning turned into an exception
 * *before* the autoloader is loaded, so a compile-time deprecation (an optional parameter before a
 * required one, a signature that does not match its parent) fails just like a runtime one.
 * Usage: php strict-run.php <fake PayPal URL>. Prints "OK <classes>" on success; anything else on
 * stdout or stderr is a failure. Used by NoDeprecationTest.
 */

error_reporting(-1);
ini_set('display_errors', 'stderr');

set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

// 1. Every class and interface of lib/, each with its parents and interfaces.
$loaded = 0;
$lib = $root.'/lib';
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if (substr($file, -4) !== '.php') {
        continue;
    }
    $class = str_replace('/', '\\', substr($file, strlen($lib) + 1, -4));
    if (! class_exists($class) && ! interface_exists($class) && ! trait_exists($class)) {
        throw new RuntimeException("$class not found");
    }
    $loaded++;
}

// 2. A payment created and read back over HTTP, with logging and the token cache on.
$dir = sys_get_temp_dir().'/paypal-strict-'.getmypid();
mkdir($dir);
try {
    $result = PayPal\Test\Scenario::run($argv[1], $dir);
} finally {
    array_map('unlink', glob($dir.'/*'));
    rmdir($dir);
}
if ($result['token'] !== 'EC-FAKE1' || $result['read_state'] !== 'approved' || $result['second_context_state'] !== 'approved') {
    throw new RuntimeException('unexpected result: '.json_encode($result));
}

// 3. Every setter of every model with null and with a value, every getter, and the JSON round trip.
//    Bad input may still throw what it threw before (InvalidArgumentException, TypeError) or warn;
//    only a deprecation fails here.
set_error_handler(function ($severity, $message, $file, $line) {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return true;
});
foreach (glob($lib.'/PayPal/Api/*.php') as $file) {
    $class = new ReflectionClass('PayPal\\Api\\'.basename($file, '.php'));
    if ($class->isAbstract() || ! $class->isSubclassOf('PayPal\\Common\\PayPalModel')) {
        continue;
    }
    foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->isStatic() || ! preg_match('/^(get|set)[A-Z]/', $method->name)) {
            continue;
        }
        $model = $class->newInstance();
        try {
            if ($method->name[0] === 's' && $method->getNumberOfParameters() === 1) {
                $method->invoke($model, null);
                $method->invoke($model, '12.50');
            } elseif ($method->getNumberOfRequiredParameters() === 0) {
                $method->invoke($model);
            }
        } catch (InvalidArgumentException $expected) {
        } catch (TypeError $expected) {
        }
    }
    $model = $class->newInstance();
    $model->fromJson($model->toJSON());
}

echo "OK $loaded";
