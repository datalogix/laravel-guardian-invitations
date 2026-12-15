<?php

use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\CodeQuality\Rector\ClassMethod\OptionalParametersAfterRequiredRector;
use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\ClassLike\AddVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnNullableTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictTypedCallRector;
use Rector\TypeDeclaration\Rector\ClassMethod\StrictArrayParamDimFetchRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use RectorLaravel\Rector\ArrayDimFetch\ServerVariableToRequestFacadeRector;
use RectorLaravel\Rector\ClassMethod\MigrateToSimplifiedAttributeRector;
use RectorLaravel\Rector\Coalesce\ApplyDefaultInsteadOfNullCoalesceRector;
use RectorLaravel\Rector\FuncCall\AppToResolveRector;
use RectorLaravel\Rector\FuncCall\UnlinkFuncCallToFileFacadeDeleteRector;
use RectorLaravel\Rector\MethodCall\AssertSeeToAssertSeeHtmlRector;
use RectorLaravel\Rector\StaticCall\CarbonToDateFacadeRector;
use RectorLaravel\Set\LaravelLevelSetList;
use RectorLaravel\Set\LaravelSetList;

// The sets and skips of Guardian's rector.php: only the rules that don't change behaviour.
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withSkip([
        '*.blade.php',
        // Guardian doesn't declare strict types: turning them on changes how scalars are coerced at runtime.
        SafeDeclareStrictTypesRector::class,
        // argv is read while the console boots, before the request holds it.
        ServerVariableToRequestFacadeRector::class,
        // They change the signatures of methods that override those of Guardian or Laravel.
        ArgumentAdderRector::class,
        OptionalParametersAfterRequiredRector::class,
        // assertSeeHtml() checks something else: the tests mean the escaped text.
        AssertSeeToAssertSeeHtmlRector::class,
        // config('key', $default) ignores the default when the key holds null, as a published config does.
        ApplyDefaultInsteadOfNullCoalesceRector::class,
        // It types the $app of the environment methods as an array.
        StrictArrayParamDimFetchRector::class,
        // The tests cover the legacy get*Attribute() accessors too.
        MigrateToSimplifiedAttributeRector::class,
        // Style the code keeps: app(), dirname(__DIR__) and unlink().
        AppToResolveRector::class,
        DirnameDirConcatStringToDirectStringPathRector::class,
        UnlinkFuncCallToFileFacadeDeleteRector::class,
        // Date::parse() gives the class of Date::use(), not the Carbon a method declares it returns.
        CarbonToDateFacadeRector::class,
        // A native return type on an action of a bundled page or controller would break a subclass overriding it without one.
        AddVoidReturnTypeWhereNoReturnRector::class => [__DIR__.'/src/Framework/Livewire/Pages', __DIR__.'/src/Framework/Inertia/Controllers'],
        ReturnNullableTypeRector::class => [__DIR__.'/src/Framework/Livewire/Pages', __DIR__.'/src/Framework/Inertia/Controllers'],
        ReturnTypeFromStrictTypedCallRector::class => [__DIR__.'/src/Framework/Livewire/Pages', __DIR__.'/src/Framework/Inertia/Controllers'],
        // It drops the @return the PHPStan level needs once the native type is left out on purpose.
        RemoveUselessReturnTagRector::class => [__DIR__.'/src/Framework/Livewire/Pages', __DIR__.'/src/Framework/Inertia/Controllers'],
        // Pest's test closures go without `: void`.
        AddClosureVoidReturnTypeWhereNoReturnRector::class => [__DIR__.'/tests'],
        // It types the closures of Pest's expectations with a mixin they don't return.
        AddArrowFunctionReturnTypeRector::class => [__DIR__.'/tests'],
    ])
    ->withPhpSets()
    ->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true)
    ->withSets([
        LaravelLevelSetList::UP_TO_LARAVEL_120,
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
    ])
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
