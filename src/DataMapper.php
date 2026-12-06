<?php

declare(strict_types=1);

namespace Wundii\DataMapper\SymfonyBundle;

use Exception;
use ReflectionException;
use Symfony\Component\HttpFoundation\Request;
use Wundii\DataMapper\DataMapper as BaseDataMapper;
use Wundii\DataMapper\Dto\CsvDto;
use Wundii\DataMapper\Enum\SourceTypeEnum;
use Wundii\DataMapper\Exception\DataMapperException;
use Wundii\DataMapper\SymfonyBundle\Enum\MapStatusEnum;

class DataMapper extends BaseDataMapper
{
    private ?string $errorMessage = null;

    private MapStatusEnum $mapStatusEnum = MapStatusEnum::AWAIT;

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function getMapStatusEnum(): MapStatusEnum
    {
        return $this->mapStatusEnum;
    }

    /**
     * @template T of object
     * @param class-string<T>|T $object
     * @param string[] $rootElementTree
     * @param bool $forceInstance // create a new instance, if no data can be found for the object
     * @return T
     * @throws DataMapperException|ReflectionException
     */
    public function request(
        Request $request,
        string|object $object,
        array $rootElementTree = [],
        bool $forceInstance = false,
    ): object {
        $sourceTypeEnum = $this->sourceType($request);
        $content = $this->content($request, $forceInstance);

        return $this->map($sourceTypeEnum, $content, $object, $rootElementTree, $forceInstance);
    }

    /**
     * @template T of object
     * @param class-string<T> $object
     * @param string[] $rootElementTree
     * @param string[] $options // csv options: separator, enclosure, escape, headerLine, firstLine
     * @return array<int|string, T>
     * @throws DataMapperException|ReflectionException
     */
    public function requestList(
        Request $request,
        string $object,
        array $rootElementTree = [],
        array $options = [],
    ): array {
        $sourceTypeEnum = $this->sourceType($request);
        $content = $this->content($request, false);

        if ($sourceTypeEnum === SourceTypeEnum::CSV) {
            $content = new CsvDto(
                $content,
                $options['separator'] ?? CsvDto::DEFAULT_SEPARATOR,
                $options['enclosure'] ?? CsvDto::DEFAULT_ENCLOSURE,
                $options['escape'] ?? CsvDto::DEFAULT_ESCAPE,
                (int) ($options['headerLine'] ?? CsvDto::DEFAULT_HEADER_LINE),
                (int) ($options['firstLine'] ?? CsvDto::DEFAULT_FIRST_LINE),
            );
        }

        return $this->list()->map($sourceTypeEnum, $content, $object, $rootElementTree);
    }

    /**
     * @template T of object
     * @param class-string<T>|T $object
     * @param string[] $rootElementTree
     * @param bool $forceInstance // create a new instance, if no data can be found for the object
     * @return ?T null if the request could not be mapped, see getErrorMessage()
     */
    public function tryRequest(
        Request $request,
        string|object $object,
        array $rootElementTree = [],
        bool $forceInstance = false,
    ): ?object {
        $this->errorMessage = null;

        try {
            $this->mapStatusEnum = MapStatusEnum::SUCCESS;
            return $this->request($request, $object, $rootElementTree, $forceInstance);
        } catch (Exception $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->mapStatusEnum = MapStatusEnum::ERROR;
            return null;
        }
    }

    /**
     * @template T of object
     * @param class-string<T> $object
     * @param string[] $rootElementTree
     * @param string[] $options // csv options: separator, enclosure, escape, headerLine, firstLine
     * @return ?array<int|string, T> null if the request could not be mapped, see getErrorMessage()
     */
    public function tryRequestList(
        Request $request,
        string $object,
        array $rootElementTree = [],
        array $options = [],
    ): ?array {
        $this->errorMessage = null;

        try {
            $this->mapStatusEnum = MapStatusEnum::SUCCESS;
            return $this->requestList($request, $object, $rootElementTree, $options);
        } catch (Exception $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->mapStatusEnum = MapStatusEnum::ERROR;
            return null;
        }
    }

    /**
     * @throws DataMapperException
     */
    private function sourceType(Request $request): SourceTypeEnum
    {
        return match ($request->headers->get('Content-Type')) {
            'application/csv', 'text/csv' => SourceTypeEnum::CSV,
            'application/json' => SourceTypeEnum::JSON,
            'application/neon', 'text/neon' => SourceTypeEnum::NEON,
            'application/xml', 'text/xml' => SourceTypeEnum::XML,
            'application/yaml', 'text/yaml' => SourceTypeEnum::YAML,
            default => throw DataMapperException::invalidArgument('Unsupported content type'),
        };
    }

    /**
     * @throws DataMapperException
     */
    private function content(Request $request, bool $allowEmpty): string
    {
        $content = $request->getContent();

        if ($content === '' && ! $allowEmpty) {
            throw DataMapperException::invalidArgument('No content provided in request');
        }

        return $content;
    }
}
