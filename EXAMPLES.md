# Examples

## Enums and dates

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;

enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Pending = 'pending';
}

// input:
// [
//     'status' => 'active',
//     'createdAt' => '2025-01-15',
// ]

class SimpleFilterDto extends AbstractDto
{
    public Status|null $status = null;

    public \DateTimeImmutable|null $createdAt = null;
}
```

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Format;
use DualMedia\DtoRequestBundle\Dto\Attribute\FromKey;
use DualMedia\DtoRequestBundle\Dto\Attribute\WithAllowedEnum;

// input:
// [
//     'status' => 'Active',       <- matched by case name, not backed value
//     'publishedAt' => '15/01/2025 14:30',
// ]

class AdvancedFilterDto extends AbstractDto
{
    #[FromKey]                                             // match by case name instead of backed value
    #[WithAllowedEnum([Status::Active, Status::Pending])] // reject Status::Inactive
    public Status|null $status = null;

    #[Format('d/m/Y H:i')]
    public \DateTimeImmutable|null $publishedAt = null;
}
```

### Time normalization with `#[Time]`

`\DateTimeImmutable::createFromFormat()` does **not** zero out missing time
components — a date-only format inherits the server's current time
(e.g. `2005-04-12 14:37:22` instead of a clean date). The `#[Time]` attribute
overwrites the time-of-day of a parsed date. It composes independently of
`#[Format]`: present means "set this time", absent means "leave it untouched",
and it works on plain ISO dates too.

A date that parses only with a warning (`2026-02-30`, which PHP would roll over to
`2026-03-02`) is rejected as invalid instead of being silently normalized.

Pass a `Time` enum case for the common presets, or any valid `H:i:s` string.
Invalid time strings are rejected at metadata warm-up, not at request time.

Because `#[Time]` and the `Time` enum share a short name, alias one on import.

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Format;
use DualMedia\DtoRequestBundle\Dto\Attribute\Time;
use DualMedia\DtoRequestBundle\Dto\Enum\Time as TimePreset;

class DateRangeDto extends AbstractDto
{
    #[Format('Y-m-d')]
    #[Time(TimePreset::StartOfDay)] // -> 00:00:00
    public \DateTimeImmutable|null $from = null;

    #[Format('Y-m-d')]
    #[Time(TimePreset::EndOfDay)]   // -> 23:59:59
    public \DateTimeImmutable|null $to = null;

    #[Format('Y-m-d')]
    #[Time('06:30:00')]             // -> 06:30:00 (custom H:i:s)
    public \DateTimeImmutable|null $at = null;

    #[Format('Y-m-d')]              // -> time left untouched (no #[Time])
    public \DateTimeImmutable|null $raw = null;
}
```

## Nested DTOs

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;

// input:
// [
//     'name' => 'John',
//     'filter' => [
//         'status' => 'active',
//         'createdAt' => '2025-01-15',
//     ],
// ]

class SingleChildDto extends AbstractDto
{
    public string|null $name = null;

    public SimpleFilterDto|null $filter = null;
}
```

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;

// input:
// [
//     'name' => 'Batch update',
//     'items' => [
//         ['status' => 'active', 'createdAt' => '2025-01-15'],
//         ['status' => 'inactive', 'createdAt' => '2025-02-20'],
//     ],
// ]

class ListChildDto extends AbstractDto
{
    public string|null $name = null;

    /** @var list<SimpleFilterDto> */
    public array $items = [];
}
```

## Loading entities

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Field;
use DualMedia\DtoRequestBundle\Dto\Attribute\FindOneBy;

// input:
// [
//     'userId' => '42',
// ]

class SimpleEntityDto extends AbstractDto
{
    #[FindOneBy]
    #[Field('id', 'userId')]
    public User|null $user = null;
}
```

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Field;
use DualMedia\DtoRequestBundle\Dto\Attribute\FindOneBy;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Component\Validator\Constraints as Assert;

// input:
// [
//     'userId' => '42',
// ]
//
// violations when userId is missing or negative:
//   path "userId" => NotNull / Positive

class ConstrainedEntityDto extends AbstractDto
{
    #[FindOneBy]
    #[Field('id', 'userId', new BuiltinType(TypeIdentifier::INT), [new Assert\NotNull(), new Assert\Positive()])]
    public User|null $user = null;
}
```

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Field;
use DualMedia\DtoRequestBundle\Dto\Attribute\FindOneBy;
use DualMedia\DtoRequestBundle\Dto\Attribute\WithErrorPath;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

// input:
// [
//     'userId' => '42',
// ]
//
// Field-level violations (missing/invalid userId):
//   path "userId"
//
// Property-level violations (entity loaded but rejected by callback):
//   path "userId" by default (first non-dynamic field input)
//   path "user_error" if #[WithErrorPath] is used (see below)

class AssertedEntityDto extends AbstractDto
{
    #[FindOneBy]
    #[Field('id', 'userId')]
    #[WithErrorPath('user_error')]     // violations on the property itself use this path
    #[Assert\Callback(callback: static function (mixed $value, ExecutionContextInterface $context): void {
        if (null !== $value && !$value->isActive()) {
            $context->buildViolation('User is not active.')
                ->addViolation();
        }
    })]
    public User|null $user = null;
}
```

### Telling `null` apart from "not found"

Sending `managerId: null` (unassign) and sending an id that matches no row both leave the property `null`.
The coerced values of the sent fields are kept before the entity is loaded, so the two can be told apart.

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Field;
use DualMedia\DtoRequestBundle\Dto\Attribute\FindOneBy;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

// input                     | $manager | getRaw('manager')  | result
// --------------------------|----------|--------------------|----------------------------------
// (no managerId)            | null     | []                 | valid, leave as is
// ['managerId' => null]     | null     | ['id' => null]     | valid, unassign
// ['managerId' => '42']     | User     | ['id' => '42']     | valid, assign
// ['managerId' => '999']    | null     | ['id' => '999']    | violation at "managerId"

class AssignManagerDto extends AbstractDto
{
    #[FindOneBy]
    #[Field('id', 'managerId')]
    #[Assert\Callback(callback: static function (mixed $value, ExecutionContextInterface $context): void {
        $dto = $context->getObject();
        assert($dto instanceof AbstractDto);

        // an id was sent, but nothing was loaded
        if (null === $value && null !== ($dto->getRaw('manager')['id'] ?? null)) {
            $context->buildViolation('Manager not found.')
                ->addViolation();
        }
    })]
    public User|null $manager = null;
}

// in the controller
if ($dto->visited('manager')) {
    $team->setManager($dto->manager); // null here means "unassign", never "not found"
}
```

`#[WhenVisited]` also accepts `virtual:` to run constraints only when that find field was present in the request,
whatever its value. Here an explicit `null` is rejected too, so the entity is required once `managerId` is sent:

```php
#[FindOneBy]
#[Field('id', 'managerId')]
#[WhenVisited(new Assert\NotNull(), virtual: 'id')]
public User|null $manager = null;
```

To answer with an action instead of a violation, pass a closure as `when`. It gets the property value and, as a
second argument, the same values as `getRaw()`. This one fires when an id was sent but nothing was loaded; sending
`null` does not trigger it:

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Action;
use DualMedia\DtoRequestBundle\Dto\Attribute\Field;
use DualMedia\DtoRequestBundle\Dto\Attribute\FindOneBy;

class AssignManagerActionDto extends AbstractDto
{
    #[FindOneBy]
    #[Field('id', 'managerId')]
    #[Action(
        when: static function (mixed $value, array $raw): bool {
            return null === $value && null !== ($raw['id'] ?? null);
        },
        statusCode: 404,
        description: 'Manager not found'
    )]
    public User|null $manager = null;
}
```

Actions only run on valid DTOs, so don't combine this with the callback above on the same property: the
violation would win and the action would never fire. Closures taking only `$value` keep working.

## Dotted paths

`#[Path(...)]` with dots walks the request array segment by segment, so a single
flat property can reach arbitrarily deep into nested input. The OpenAPI schema
is also emitted as nested `object` properties matching the path.

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\Path;

// input:
// [
//     'inner' => [
//         'child' => [
//             'something' => [
//                 'here' => 'field data',
//             ],
//         ],
//     ],
// ]
//
// OpenAPI request body:
// properties:
//   inner:
//     type: object
//     properties:
//       child:
//         type: object
//         properties:
//           something:
//             type: object
//             properties:
//               here:
//                 type: string

class DeepDottedPathDto extends AbstractDto
{
    #[Path('inner.child.something.here')]
    public string|null $here = null;
}
```

## Root-level DTOs

`#[AsRoot]` reads the child DTO's fields directly from the parent's request bag,
without an extra nesting key.

```php
use DualMedia\DtoRequestBundle\Dto\AbstractDto;
use DualMedia\DtoRequestBundle\Dto\Attribute\AsRoot;

// input (note: no "items" key, data is at the root):
// [
//     ['status' => 'active', 'createdAt' => '2025-01-15'],
//     ['status' => 'inactive', 'createdAt' => '2025-02-20'],
// ]

class RootListDto extends AbstractDto
{
    /** @var list<SimpleFilterDto> */
    #[AsRoot]
    public array $items = [];
}
```
