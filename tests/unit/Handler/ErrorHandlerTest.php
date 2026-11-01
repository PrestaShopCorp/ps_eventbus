<?php

namespace PrestaShop\Module\PsEventbus\Tests\Handler;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PsEventbus\Handler\ErrorHandler\ErrorHandler;

class ErrorHandlerTest extends TestCase
{
    public function testDoesNotBuildTheSentryTagsWhenBuilt()
    {
        $errorHandler = new ErrorHandler('https://public-key@sentry.invalid/42', 'test');

        $tags = new \ReflectionProperty(ErrorHandler::class, 'tags');
        $tags->setAccessible(true);

        $this->assertNull($tags->getValue($errorHandler));
    }
}
