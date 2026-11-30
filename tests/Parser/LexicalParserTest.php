<?php

namespace Metarisc\LexicalParser\Tests\Parser;

use PHPUnit\Framework\TestCase;
use Metarisc\LexicalParser\Nodes\TabNode;
use Metarisc\LexicalParser\Nodes\RootNode;
use Metarisc\LexicalParser\Parser\LexicalParser;
use Metarisc\LexicalParser\Renderer\OdtRenderer;
use Metarisc\LexicalParser\Nodes\HorizontalRuleNode;
use Metarisc\LexicalParser\Nodes\Element\UnknownNode;
use Metarisc\LexicalParser\Nodes\Element\ParagraphNode;
use Metarisc\LexicalParser\Nodes\Element\Text\LinkNode;
use Metarisc\LexicalParser\Nodes\Element\Text\TextNode;
use Metarisc\LexicalParser\Nodes\Element\List\ListItemNode;

final class LexicalParserTest extends TestCase
{
    public function testInvalidJsonThrows() : void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('JSON Lexical invalide');

        (new LexicalParser())->parse('{not json');
    }

    public function testMissingRootThrows() : void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LexicalParser())->parse('{"foo": 1}');
    }

    public function testRootMustBeOfTypeRoot() : void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LexicalParser())->parse('{"root": {"type": "paragraph"}}');
    }

    public function testMissingTypeThrows() : void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LexicalParser())->parse('{"root": {"type": "root", "children": [{"text": "x"}]}}');
    }

    public function testAcceptsEditorStateWrapper() : void
    {
        $root = (new LexicalParser())->parse('{"editorState": {"root": {"type": "root", "children": []}}}');

        self::assertInstanceOf(RootNode::class, $root);
    }

    public function testParseAndRenderRequiresRenderer() : void
    {
        $this->expectException(\LogicException::class);

        (new LexicalParser())->parseAndRender('{"root": {"type": "root", "children": []}}');
    }

    public function testParseAndRender() : void
    {
        $parser = new LexicalParser();
        $parser->setRenderer(new OdtRenderer());

        self::assertStringContainsString('<office:body>', $parser->parseAndRender('{"root": {"type": "root", "children": []}}'));
    }

    public function testBuildsTypedNodes() : void
    {
        $root = (new LexicalParser())->parse((string) json_encode(['root' => ['type' => 'root', 'children' => [
            ['type' => 'paragraph', 'children' => [
                ['type' => 'autolink', 'url' => 'https://example.com', 'children' => [['type' => 'text', 'text' => 'a']]],
                ['type' => 'tab'],
                ['type' => 'hashtag', 'text' => '#tag'],
            ]],
            ['type' => 'horizontalrule'],
            ['type' => 'list', 'listType' => 'check', 'children' => [['type' => 'listitem', 'checked' => true, 'children' => []]]],
            ['type' => 'my-custom-node', 'children' => []],
        ]]]));

        [$paragraph, $hr, $list, $custom] = $root->getChildren();

        self::assertInstanceOf(ParagraphNode::class, $paragraph);
        [$link, $tab, $hashtag] = $paragraph->getChildren();
        self::assertInstanceOf(LinkNode::class, $link);
        self::assertInstanceOf(TabNode::class, $tab);
        self::assertInstanceOf(TextNode::class, $hashtag);
        self::assertSame('#tag', $hashtag->getText());

        self::assertInstanceOf(HorizontalRuleNode::class, $hr);

        $item = $list->getChildren()[0];
        self::assertInstanceOf(ListItemNode::class, $item);
        self::assertTrue($item->isChecked());

        self::assertInstanceOf(UnknownNode::class, $custom);
        self::assertSame('my-custom-node', $custom->getType());
    }

    public function testRejectsTooDeepTrees() : void
    {
        $node = ['type' => 'text', 'text' => 'x'];
        for ($i = 0; $i < 300; ++$i) {
            $node = ['type' => 'unknown', 'children' => [$node]];
        }

        $this->expectException(\InvalidArgumentException::class);

        (new LexicalParser())->parse((string) json_encode(['root' => ['type' => 'root', 'children' => [$node]]], 0, 1000));
    }
}
