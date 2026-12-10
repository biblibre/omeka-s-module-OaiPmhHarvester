<?php

namespace OaiPmhHarvester\Form;

use Laminas\Form\Form;
use Omeka\Module\Manager as ModuleManager;
use Omeka\Api\Manager as ApiManager;

/**
 * @extends Form<mixed>
 */
class MappingForm extends Form
{
    protected ModuleManager $moduleManager;
    protected ApiManager $apiManager;

    public function setModuleManager(ModuleManager $moduleManager): void
    {
        $this->moduleManager = $moduleManager;
    }

    public function setApiManager(ApiManager $apiManager): void
    {
        $this->apiManager = $apiManager;
    }

    public function init(): void
    {
        $this->add([
            'name' => 'property',
            'type' => \Omeka\Form\Element\PropertySelect::class,
            'options' => [
                'label' => 'Destination property', // @translate
                'term_as_value' => true,
            ],
            'attributes' => [
                'data-field-data-key' => 'property',
                'required' => true,
            ],
        ]);

        $typeValueOptions = [
            'literal' => 'Text', // @translate
            'uri' => 'URI', // @translate
        ];

        // Support for custom vocab module
        $customVocabModule = $this->moduleManager->getModule('CustomVocab');
        if ($customVocabModule && $customVocabModule->getState() === 'active') {
            $vocabs = $this->apiManager->search('custom_vocabs');
            foreach ($vocabs->getContent() as $vocab) {
                // Item set custom vocabs are not supported by the converter.
                if ($vocab->type() === 'resource') {
                    continue;
                }
                $typeValueOptions['customvocab:' . $vocab->id()] = 'CustomVocab - ' . $vocab->label();
            }
        }

        $this->add([
            'name' => 'type',
            'type' => \Laminas\Form\Element\Select::class,
            'options' => [
                'label' => 'Destination type', // @translate
                'value_options' => $typeValueOptions,
            ],
            'attributes' => [
                'data-field-data-key' => 'type',
                'required' => true,
            ],
        ]);

        $this->add([
            'name' => 'xpath-cond',
            'type' => \Laminas\Form\Element\Textarea::class,
            'options' => [
                'label' => 'XPath condition', // @translate
                'info' => 'XPath expression, relative to the <oai:record> element, for instance "oai:metadata/oai_dc:dc/dc:title". Condition is considered met when the expression evaluates to true, a non-empty node list, a non-empty string or a number different than zero. An empty condition is considered as always true.', // @translate
            ],
            'attributes' => [
                'data-field-data-key' => 'xpath-cond',
                'class' => 'oaipmhharvester-monospace',
                'placeholder' => "For instance:\n.//dc:rights = \"Restricted Access\"", // @translate
            ],
        ]);

        $this->add([
            'name' => 'truthy-kind',
            'type' => \Laminas\Form\Element\Select::class,
            'options' => [
                'label' => 'Operation', // @translate
                'info' => 'Operation to run when the condition is true, or when there is no condition.', // @translate
                'empty_option' => 'Select an operation kind', // @translate
                'value_options' => [
                    'xpath-query' => 'Query value', // @translate
                    'create-value' => 'Create value', // @translate
                ],
            ],
            'attributes' => [
                'data-field-data-key' => 'truthy-kind',
                'class' => 'oaipmhharvester-monospace',
                'required' => true,
            ],
        ]);
        $this->add([
            'name' => 'truthy-input',
            'type' => \Laminas\Form\Element\Textarea::class,
            'options' => [
                'label' => 'XPath expression or literal value',
                'info' => 'For "Query value": XPath expression, relative to the <oai:record> element, for instance "oai:metadata/oai_dc:dc/dc:title". For "Create value": the value to create.', // @translate
            ],
            'attributes' => [
                'data-field-data-key' => 'truthy-input',
                'class' => 'oaipmhharvester-monospace',
                'placeholder' => "XPath or value depending on the operation kind", // @translate
                'required' => true,
            ],
        ]);

        $this->add([
            'name' => 'truthy-replacements',
            'type' => \Laminas\Form\Element\Textarea::class,
            'options' => [
                'label' => 'Replacements', // @translate
                'info' => 'Text replacements to perform. One per line. Format: old-value = new-value. Replacement is done only if the value matches exactly.', // @translate
            ],
            'attributes' => [
                'data-field-data-key' => 'truthy-replacements',
                'placeholder' => "old value 1 = new value 1\nold value 2 = new value 2", // @translate
            ],
        ]);
        $this->add([
            'name' => 'falsy-kind',
            'type' => \Laminas\Form\Element\Select::class,
            'options' => [
                'label' => 'Operation', // @translate
                'info' => 'Operation to run when the condition is false. Leave empty to do nothing.', // @translate
                'empty_option' => 'None (do nothing)', // @translate
                'value_options' => [
                    'xpath-query' => 'Query value', // @translate
                    'create-value' => 'Create value', // @translate
                ],
            ],
            'attributes' => [
                'data-field-data-key' => 'falsy-kind',
                'class' => 'oaipmhharvester-monospace',
            ],
        ]);
        $this->add([
            'name' => 'falsy-input',
            'type' => \Laminas\Form\Element\Textarea::class,
            'options' => [
                'label' => 'XPath expression or literal value',
                'info' => 'For "Query value": XPath expression, relative to the <oai:record> element, for instance "oai:metadata/oai_dc:dc/dc:title". For "Create value": the value to create.', // @translate
            ],
            'attributes' => [
                'data-field-data-key' => 'falsy-input',
                'class' => 'oaipmhharvester-monospace',
                'placeholder' => "XPath or value depending on the operation kind", // @translate
            ],
        ]);
        $this->add([
            'name' => 'falsy-replacements',
            'type' => \Laminas\Form\Element\Textarea::class,
            'options' => [
                'label' => 'Replacements', // @translate
                'info' => 'Text replacements to perform. One per line. Format: old-value = new-value. Replacement is done only if the value matches exactly.', // @translate
            ],
            'attributes' => [
                'data-field-data-key' => 'falsy-replacements',
                'placeholder' => "old value 1 = new value 1\nold value 2 = new value 2", // @translate
            ],
        ]);
    }
}
