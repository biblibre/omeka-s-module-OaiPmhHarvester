<?php

namespace OaiPmhHarvester\Converter;

use CustomVocab\Api\Representation\CustomVocabRepresentation;
use DOMElement;
use DOMXPath;
use DOMNodeList;
use Generator;
use Laminas\Form\Form;
use Laminas\InputFilter\InputFilterInterface;
use Laminas\Log\LoggerInterface;
use Laminas\View\HelperPluginManager;
use Laminas\View\Renderer\PhpRenderer;
use OaiPmhHarvester\OaiPmh\OaiRecord;
use OaiPmhHarvester\Form\Element\Fields;
use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\PropertyRepresentation;
use Omeka\Form\Element\ArrayTextarea;

class XPathConverter implements ConfigurableConverterInterface
{
    protected ApiManager $apiManager;
    protected HelperPluginManager $viewHelperManager;
    protected LoggerInterface $logger;

    /** @var CustomVocabRepresentation[] */
    protected array $customVocabs = [];

    public function __construct(ApiManager $apiManager, HelperPluginManager $viewHelperManager, LoggerInterface $logger)
    {
        $this->apiManager = $apiManager;
        $this->viewHelperManager = $viewHelperManager;
        $this->logger = $logger;
    }

    public function getLabel(): string
    {
        return 'XPath converter'; // @translate
    }

    /**
     * Add the value to $valueData according to the custom vocab type.
     *
     * Only "terms" and "URIs" custom vocabs are supported.
     *
     * @return bool false if the value is not valid for the custom vocab
     */
    protected function setCustomVocabValue(array &$valueData, string $value, int $vocab_id): bool
    {
        $vocab = $this->getCustomVocab($vocab_id);
        switch ($vocab->type()) {
            case 'literal':
                $valid = in_array($value, $vocab->terms() ?? []);
                if ($valid) {
                    $valueData['@value'] = $value;
                }
                break;
            case 'uri':
                $uris = $vocab->uris() ?? [];
                $valid = array_key_exists($value, $uris);
                if ($valid) {
                    $valueData['@id'] = $value;
                    if (strlen((string) $uris[$value])) {
                        $valueData['o:label'] = $uris[$value];
                    }
                }
                break;
            default:
                $this->logger->err(sprintf('Unsupported Custom Vocab type "%s" for Custom Vocab: %s', $vocab->type(), $vocab->label()));
                return false;
        }
        if (!$valid) {
            $this->logger->err(sprintf('Invalid value "%s" for Custom Vocab: %s', $value, $vocab->label()));
        }
        return $valid;
    }

    /**
     * This function evaluates an xpath expression correctly and makes the differenciation
     * between an eroneous call and an XPath expression returning false.
     */
    protected function evalXpath(DOMXPath $xpath, DOMElement $element, string $expr): mixed
    {
        // Other code running in the job process (event listeners, libraries)
        // may change this global setting, so set it here.
        $previousUseInternalErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $xpath_result = $xpath->evaluate($expr, $element);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseInternalErrors);
        if ($xpath_result === false && $errors) {
            $errors_string = implode("\n\t", array_map(fn ($it) => sprintf("LibXml error code %d : %s", $it->code, trim($it->message)), $errors));
            $this->logger->err(sprintf("Errors while executing XPath expression %s : \n %s", $expr, $errors_string));
            return null;
        }
        return $xpath_result;
    }

    /**
     * @return an array that can be passed directly as 2nd parameter of
     *         \Omeka\Api\Manager::batchCreate
     */
    public function convert(OaiRecord $record, array $settings = []): Generator
    {
        $xpath = $record->getDOMXPath();
        $element = $record->getDOMElement();

        foreach ($settings['namespaces'] ?? [] as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }

        $itemData = [];
        foreach ($settings['mappings'] ?? [] as $mapping) {
            $property = $this->getPropertyByTerm($mapping['property']);
            if (!$property) {
                $this->logger->err(sprintf('Unknown property: %s', $mapping['property']));
                continue;
            }

            $branch = $this->selectBranch($xpath, $element, $mapping);
            if ($branch === null) {
                continue;
            }

            $type = $mapping['type'] ?? 'literal';
            foreach ($this->getBranchValues($xpath, $element, $mapping, $branch) as [$value, $lang]) {
                $this->addValueToItem($itemData, $property, $type, $value, $lang);
            }
        }

        $itemId = yield $itemData;
    }

    /**
     * Evaluate the condition of a mapping rule.
     *
     * @return string|null "truthy" or "falsy", or null if the condition failed
     */
    protected function selectBranch(DOMXPath $xpath, DOMElement $element, array $mapping): ?string
    {
        $condition = $mapping['xpath-cond'] ?? '';
        if ($condition === '') {
            return 'truthy';
        }

        $result = $this->evalXpath($xpath, $element, $condition);
        if ($result === null) {
            $this->logger->err(sprintf('Error while executing xpath condition for %s.', $mapping['property']));
            return null;
        }

        return $this->isTruthy($result) ? 'truthy' : 'falsy';
    }

    protected function isTruthy($xpathResult): bool
    {
        return $xpathResult instanceof DOMNodeList
            ? $xpathResult->length > 0
            : (bool) $xpathResult;
    }

    /**
     * Get the values produced by the operation of a branch.
     *
     * @return array<array{0: string, 1: ?string}> List of [value, lang]
     */
    protected function getBranchValues(DOMXPath $xpath, DOMElement $element, array $mapping, string $branch): array
    {
        $operation = $mapping["$branch-kind"] ?? '';
        $input = $mapping["$branch-input"] ?? '';
        $property = $mapping['property'];

        // The "else" operation is optional: nothing to do.
        if ($operation === '' && $branch === 'falsy') {
            return [];
        }

        switch ($operation) {
            case 'xpath-query':
                if ($input === '') {
                    $this->logger->err(sprintf('Missing xpath query for %s branch of property %s.', $branch, $property));
                    return [];
                }
                $replacements = $this->stringToKeyValues($mapping["$branch-replacements"] ?? '');
                return $this->queryValues($xpath, $element, $input, $replacements);

            case 'create-value':
                if ($input === '') {
                    $this->logger->err(sprintf('Missing value for create value for %s branch of property %s.', $branch, $property));
                    return [];
                }
                return [[$input, null]];

            case '':
                $this->logger->err(sprintf('Missing operation kind for property %s in branch %s.', $property, $branch));
                return [];

            default:
                $this->logger->err(sprintf('Unknown operation kind "%s" for property %s.', $operation, $property));
                return [];
        }
    }

    /**
     * @return array<array{0: string, 1: ?string}> List of [value, lang]
     */
    protected function queryValues(DOMXPath $xpath, DOMElement $element, string $query, array $replacements): array
    {
        $result = $this->evalXpath($xpath, $element, $query);
        if ($result === null) {
            $this->logger->err(sprintf('Error while executing xpath query: %s', $query));
            return [];
        }

        // Scalar result (string, number or boolean).
        if (!$result instanceof DOMNodeList) {
            $value = (string) $result;
            return $value === '' ? [] : [[$replacements[$value] ?? $value, null]];
        }

        $values = [];
        foreach ($result as $node) {
            $value = trim($node->textContent);
            if ($value === '') {
                continue;
            }
            $lang = $node instanceof DOMElement ? trim($node->getAttribute('xml:lang')) : '';
            $values[] = [$replacements[$value] ?? $value, $lang ?: null];
        }
        return $values;
    }

    /**
     * @param array<string,mixed> $itemData
     */
    protected function addValueToItem(array &$itemData, PropertyRepresentation $property, string $type, string $value, ?string $lang = null): void
    {
        $valueData = [
            'property_id' => $property->id(),
            'is_public' => true,
            'type' => $type,
        ];

        if ($type === 'uri') {
            $valueData['@id'] = $value;
        } elseif ($type === 'literal') {
            $valueData['@value'] = $value;
        } elseif (str_starts_with($type, 'customvocab')) {
            if (!$this->setCustomVocabValue($valueData, $value, (int) explode(':', $type)[1])) {
                return;
            }
        }

        if ($lang) {
            if (isset($valueData['@id'])) {
                $valueData['o:lang'] = $lang;
            } else {
                $valueData['@language'] = $lang;
            }
        }

        $itemData[$property->term()] ??= [];
        $itemData[$property->term()][] = $valueData;
    }

    public function addConfigurationFormElements(Form $form): void
    {
        $configuration = $form->getOption('configuration');

        $url = $this->viewHelperManager->get('Url');

        $form->get('o:settings')->add([
            'name' => 'namespaces',
            'type' => ArrayTextarea::class,
            'options' => [
                'label' => 'XML namespaces', // @translate
                'info' => 'XML namespaces used in the XPath mappings should be registered here, one per line, in the format: <code>prefix = namespace-uri</code>.<br>For instance: <code>oai_dc = http://www.openarchives.org/OAI/2.0/oai_dc/</code>.<br>The <code>oai</code> namespace is always registered and does not need to be listed here.', // @translate
                'escape_info' => false,
                'as_key_value' => true,
            ],
            'attributes' => [
                'placeholder' => "oai_dc = http://www.openarchives.org/OAI/2.0/oai_dc/\ndc = http://purl.org/dc/elements/1.1/",
                'rows' => 5,
            ],
        ]);

        $form->get('o:settings')->add([
            'name' => 'mappings',
            'type' => Fields::class,
            'options' => [
                'label' => 'Mappings', // @translate
                'empty_option' => 'Add a mapping', // @translate
                'field_list_url' => $url('admin/oaipmhharvester/mappings', ['action' => 'list'], ['query' => ['configuration_id' => $configuration->id()]]),
                'field_row_url' => $url('admin/oaipmhharvester/mappings', ['action' => 'row'], ['query' => ['configuration_id' => $configuration->id()]]),
                'field_edit_sidebar_url' => $url('admin/oaipmhharvester/mappings', ['action' => 'edit-sidebar'], ['query' => ['configuration_id' => $configuration->id()]]),
            ],
        ]);
    }

    public function addConfigurationFormInputFilters(Form $form, InputFilterInterface $inputFilter): void
    {
    }

    public function getConfigurationDetails(PhpRenderer $renderer, array $settings): string
    {
        return $renderer->partial('oai-pmh-harvester/common/xpath-converter-details', ['settings' => $settings]);
    }

    public function getConfigurationDetailsFull(PhpRenderer $renderer, array $settings): string
    {
        return $renderer->partial('oai-pmh-harvester/common/xpath-converter-details-full', ['settings' => $settings]);
    }

    protected function getPropertyByTerm(string $term): ?PropertyRepresentation
    {
        $properties = $this->apiManager->search('properties', ['term' => $term])->getContent();

        return $properties ? $properties[0] : null;
    }

    protected function getCustomVocab(int $id): CustomVocabRepresentation
    {
        if (!isset($this->customVocabs[$id])) {
            $this->customVocabs[$id] = $this->apiManager->read('custom_vocabs', $id)->getContent();
        }

        return $this->customVocabs[$id];
    }

    protected function stringToKeyValues(string $string): array
    {
        $result = [];
        foreach ($this->stringToList($string) as $keyValue) {
            [$key, $value] = array_map('trim', explode('=', $keyValue, 2));
            $result[$key] = $value;
        }

        return $result;
    }

    protected function stringToList(string $string): array
    {
        return array_filter(array_map('trim', explode("\n", $this->fixEndOfLine($string))), 'strlen');
    }

    protected function fixEndOfLine(string $string): string
    {
        return str_replace(["\r\n", "\n\r", "\r"], ["\n", "\n", "\n"], $string);
    }
}
