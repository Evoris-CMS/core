<?php

namespace Evoris\Core\Normalizer;

use Evoris\Core\Atrribute\Page as PageAttribute;
use Evoris\Core\Page\PageInterface;
use Patchlevel\Hydrator\Normalizer\InvalidArgument;
use Patchlevel\Hydrator\Normalizer\Normalizer;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\PropertyNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Serializer\SerializerInterface;

#[\Attribute(\Attribute::TARGET_CLASS|\Attribute::TARGET_PROPERTY)]
final class PageNormalizer implements Normalizer
{
    /** @var array<string, class-string> */
    private static array $pageClass = [];

    private ?SerializerInterface $serializer = null;

    public function normalize(mixed $value): string
    {
        if(!$value instanceof PageInterface) {
            throw InvalidArgument::withWrongType(PageInterface::class, $value);
        }

        $refl = new \ReflectionClass($value);

        $attributes = $refl->getAttributes(PageAttribute::class);

        if(count($attributes) === 0) {
            throw new InvalidArgument(sprintf('Page must have a attribute %s', PageAttribute::class));
        }

        $data = [
            'class' => $attributes[0]->newInstance()->name,
            'data' => $this->serializer()->serialize($value, 'json'),
        ];

        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function denormalize(mixed $value): PageInterface|null
    {
        if($value === null) {
            return null;
        }

        $data = json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        $object = $this->serializer()->deserialize($data['data'], self::getPageClass($data['class']), 'json');

        if($object instanceof PageInterface) {
            return $object;
        }

        throw new InvalidArgument(sprintf('Class %s is not a page', $data['class']));
    }

    private function serializer(): SerializerInterface
    {
        return $this->serializer ??= new Serializer([new PropertyNormalizer()], [new JsonEncoder()]);
    }

    private static function getPageClasses(): array
    {
        if(count(self::$pageClass) !== 0) {
            return self::$pageClass;
        }

        foreach (get_declared_classes() as $class) {
            try {
                $reflection = new \ReflectionClass($class);
            } catch (\ReflectionException) {
                continue;
            }

            if(!$reflection->implementsInterface(PageInterface::class)) {
                continue;
            }

            $attributes = $reflection->getAttributes(PageAttribute::class);
            if(count($attributes) === 0) {
                continue;
            }

            self::$pageClass[$attributes[0]->newInstance()->name] = $class;
        }

        return self::$pageClass;
    }

    private static function getPageClass(string $class): string
    {
        $pageClasses = self::getPageClasses();

        if(!array_key_exists($class, $pageClasses)) {
            throw new InvalidArgument(sprintf('Class %s is not a page', $class));
        }

        return $pageClasses[$class];
    }
}
