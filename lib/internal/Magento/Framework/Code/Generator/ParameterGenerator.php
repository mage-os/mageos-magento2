<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Code\Generator;

use Magento\Framework\ObjectManager\Attribute\OptionalDependency;

/**
 * Preserve supported parameter attributes alongside Laminas parameter declarations.
 */
class ParameterGenerator extends \Laminas\Code\Generator\ParameterGenerator
{
    /**
     * @var bool
     */
    private bool $sensitiveParameter = false;

    /**
     * @var bool
     */
    private bool $optionalDependency = false;

    /**
     * Mark an optional dependency on a generated parameter.
     *
     * @param bool $optional
     * @return $this
     */
    public function setOptionalDependency(bool $optional): self
    {
        $this->optionalDependency = $optional;
        return $this;
    }

    /**
     * Set whether the parameter must be redacted in stack traces.
     *
     * @param bool $sensitiveParameter
     * @return $this
     */
    public function setSensitiveParameter(bool $sensitiveParameter): self
    {
        $this->sensitiveParameter = $sensitiveParameter;
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function generate()
    {
        $attributes = $this->sensitiveParameter ? '#[\\SensitiveParameter] ' : '';
        if ($this->optionalDependency) {
            $attributes .= '#[\\' . OptionalDependency::class . '] ';
        }
        return $attributes . parent::generate();
    }
}
