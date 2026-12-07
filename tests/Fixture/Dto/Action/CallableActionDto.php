<?php

declare(strict_types=1);

namespace DualMedia\DtoRequestBundle\Tests\Fixture\Dto\Action;

use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Action;

class CallableActionDto extends AbstractDto
{
    #[Action(when: is_null(...), statusCode: 404)]
    public int|null $value = null;

    // built-in with an optional second parameter: must not receive the raw values
    #[Action(when: is_callable(...), statusCode: 404)]
    public int|null $other = null;

    // second parameter is not the raw values array: must keep its default
    #[Action(
        when: static function (mixed $value, bool $strict = false): bool {
            return null === $value && !$strict;
        },
        statusCode: 404
    )]
    public int|null $third = null;
}
