<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */

namespace Magento\Framework;

use ReflectionClass;
use ReflectionParameter;
use Magento\Framework\Interception\Code\InterfaceValidator;
use Magento\Framework\ObjectManager\Attribute\OptionalDependency;

/**
 * Returns a reflection parameter's class if possible.
 */
trait GetParameterClassTrait
{
    /**
     * Get class by reflection parameter
     *
     * @param ReflectionParameter $reflectionParameter
     *
     * @return ReflectionClass|null
     * @throws ReflectionException
     */
    private function getParameterClass(ReflectionParameter $reflectionParameter): ?ReflectionClass
    {
        $parameterType = $reflectionParameter->getType();
        // In PHP8, $parameterType could be an instance of ReflectionUnionType, which doesn't have isBuiltin method.
        if ($parameterType !== null && method_exists($parameterType, 'isBuiltin') === false) {
            return null;
        }

        // get $parameterType package name
        $parameterPackage = strstr(trim((string)$parameterType), "\\", true);

        if ($parameterType
            && !$parameterType->isBuiltin()
            && !in_array($parameterPackage, InterfaceValidator::$optionalPackages)
        ) {
            try {
                return new ReflectionClass($parameterType->getName());
            } catch (\ReflectionException $exception) {
                if ($this->canOmitDependency($reflectionParameter)) {
                    return null;
                }
                throw $exception;
            }
        } else {
            return null;
        }
    }

    /**
     * Only explicitly optional constructor dependencies with a null default can be omitted.
     *
     * @param ReflectionParameter $parameter
     * @return bool
     */
    private function canOmitDependency(ReflectionParameter $parameter): bool
    {
        return $parameter->getAttributes(OptionalDependency::class)
            && $parameter->isDefaultValueAvailable()
            && $parameter->getDefaultValue() === null;
    }
}
