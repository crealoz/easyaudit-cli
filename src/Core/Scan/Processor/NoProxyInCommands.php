<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Classes;
use EasyAudit\Core\Scan\Util\Content;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Core\Scan\Util\Xml;

class NoProxyInCommands extends AbstractProcessor
{
    protected string $diFile = '';

    public function getIdentifier(): string
    {
        return 'noProxyUsedInCommands';
    }

    /**
     * @throws \ReflectionException
     */
    public function process(array $files): void
    {
        // Build class hierarchy from PHP files so resolveClassToFile can use the classToFile map
        if (!empty($files['php'])) {
            Classes::buildClassHierarchy($files['php']);
        }

        foreach ($files['di'] ?? [] as $file) {
            $content = Xml::loadFile($file);

            if ($content === false) {
                continue;
            }
            $this->diFile = $file;
            // Check both CommandList and CommandListInterface (both are valid for registering commands)
            $xpath = '//type[@name=\'Magento\Framework\Console\CommandList\' '
                . 'or @name=\'Magento\Framework\Console\CommandListInterface\']//item';
            $commandsListNode = $content->xpath($xpath);
            foreach ($commandsListNode as $commandNode) {
                $this->manageCommandNode($commandNode, $content);
            }
        }

        if (!empty($this->results)) {
            echo "  \033[33m!\033[0m Commands without proxy: \033[1;33m" . count($this->results) . "\033[0m\n";
        }
    }

    /**
     * Manage each command node, check if it has proxies in its constructor
     *
     * @param  \SimpleXMLElement $commandNode
     * @param  \SimpleXMLElement $input
     * @return void
     * @throws \ReflectionException
     */
    private function manageCommandNode(\SimpleXMLElement $commandNode, \SimpleXMLElement $input): void
    {
        $commandClassName = (string)$commandNode;
        $filePath = Classes::resolveClassToFile($commandClassName);
        if ($filePath === null) {
            return ;
        }
        $proxies = $this->getCommandProxies($input, $commandClassName);
        $fileContent = file_get_contents($filePath);
        $constructorParameters = Classes::parseConstructorParameters($fileContent);
        $importedClasses = Classes::parseImportedClasses($fileContent);
        /**
         * Once we have constructor parameters and imported classes, we can get the full class names of the parameters.
         */
        $consolidatedParameters = Classes::consolidateParameters($constructorParameters, $importedClasses);
        if (empty($proxies) || count($proxies) < count($constructorParameters) - 1) {
            foreach ($consolidatedParameters as $paramName => $parameterClassName) {
                $proxyClass = $parameterClassName . '\Proxy';
                // di.xml class names are written without the leading backslash the parser adds
                if (!str_contains($parameterClassName, 'Factory') && !in_array(ltrim($proxyClass, '\\'), $proxies)) {
                    $this->foundCount++;
                    $msg = "Command $commandClassName should use a Proxy for "
                        . "$parameterClassName (parameter $paramName in constructor). "
                        . "Change it in " . $this->diFile;
                    $this->results[] = Formater::formatError(
                        $filePath,
                        Content::getLineNumber($fileContent, $paramName),
                        $msg,
                        'medium',
                        0,
                        [
                            'diFile' => $this->diFile,
                            'type' => $commandClassName,
                            'argument' => ltrim($paramName, '$'),
                            'proxy' => $proxyClass,
                        ]
                    );
                }
            }
        }
    }

    /**
     * Get all proxies used in the command class
     *
     * @param  \SimpleXMLElement $input
     * @param  string            $commandClass
     * @return array
     */
    private function getCommandProxies($input, $commandClass)
    {
        $commandsListNode = $input->xpath('//type[@name=\'' . $commandClass . '\']//argument');

        $proxies = [];
        foreach ($commandsListNode as $commandsNode) {
            $argumentClassName = (string)$commandsNode;
            if (str_contains($argumentClassName, 'Proxy')) {
                $proxies[] = ltrim($argumentClassName, '\\');
            }
        }
        return $proxies;
    }

    public function getFileType(): string
    {
        return 'di';
    }

    public function getMessage(): string
    {
        return 'Commands should use proxies for their injections. Doing so improves performances especially for crons.';
    }

    public function getLongDescription(): string
    {
        return 'Detects CLI Command classes that inject dependencies without using the proxy pattern.' . "\n"
            . 'Impact: Every registered command is instantiated during Magento CLI bootstrap, even when '
            . 'an unrelated command is being executed. All constructor dependencies are built eagerly for '
            . 'every CLI invocation, including every cron run. This produces significant and entirely '
            . 'unnecessary memory overhead.' . "\n"
            . 'Why change: On installations with many commands and heavy dependencies (Session, '
            . 'Collection, ResourceModel), the cumulative instantiation cost adds up on every single '
            . 'cron tick, wasting resources for code paths that are never reached.' . "\n"
            . 'How to fix: Configure proxies in di.xml for heavy dependencies: <argument '
            . 'name="paramName" xsi:type="object">Heavy\Class\Proxy</argument>. Proxies defer '
            . 'instantiation until first method access, eliminating the eager construction cost.';
    }

    public function getName(): string
    {
        return 'No Proxy in Commands';
    }
}
