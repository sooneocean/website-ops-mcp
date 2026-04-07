<?php

namespace App\Mcp;

/**
 * MCP Prompts for website operations
 * Prompts provide reusable prompt templates for AI decision-making
 */
class WebsiteOpsPrompts
{
    /**
     * Prompt: generate_article_meta
     * Template for generating article meta tags
     */
    public static function generateArticleMeta(): string
    {
        return <<<'PROMPT'
You are an SEO content specialist. Given the article snapshot below, generate professional meta tags.

Article: {article_title}
Content: {article_content}

Generate:
1. meta_title (60 chars max, include main keyword)
2. meta_description (160 chars max, clear value proposition)
3. og_title (50 chars, engaging for social)
4. og_description (120 chars, shareable summary)

Format as JSON with keys: meta_title, meta_description, og_title, og_description
PROMPT;
    }

    /**
     * Prompt: generate_category_seo
     * Template for generating category page SEO content
     */
    public static function generateCategorySeo(): string
    {
        return <<<'PROMPT'
You are an SEO specialist optimizing category pages. Given the category details below, generate SEO content.

Category: {category_name}
Description: {category_description}
Article count: {article_count}

Generate:
1. h1_title (main heading, keyword-rich)
2. meta_title (60 chars max)
3. meta_description (160 chars max)
4. og_title (50 chars)
5. og_description (120 chars)
6. intro_copy (2-3 sentences for category intro)

Format as JSON with keys: h1_title, meta_title, meta_description, og_title, og_description, intro_copy
PROMPT;
    }

    /**
     * Prompt: classify_article_with_master_tags
     * Template for suggesting tags for an article
     */
    public static function classifyArticleWithMasterTags(): string
    {
        return <<<'PROMPT'
You are a content tagging specialist. Given the article and available tags, suggest the most relevant tags.

Article title: {article_title}
Article content: {article_content}

Available tags in library '{library_code}':
{available_tags}

Select 3-5 most relevant tag IDs that best describe this article's content, audience, and intent.

Respond with a JSON array: [tag_id1, tag_id2, tag_id3]
PROMPT;
    }

    /**
     * Get all prompt metadata for MCP discovery
     */
    public static function getPromptDefinitions(): array
    {
        return [
            [
                'name' => 'generate_article_meta',
                'description' => 'Generate SEO meta tags for an article (title, description, OG tags)',
                'arguments' => [
                    [
                        'name' => 'article_title',
                        'description' => 'Article title',
                        'required' => true,
                    ],
                    [
                        'name' => 'article_content',
                        'description' => 'Article content or excerpt',
                        'required' => true,
                    ],
                ],
            ],
            [
                'name' => 'generate_category_seo',
                'description' => 'Generate SEO content for a category page',
                'arguments' => [
                    [
                        'name' => 'category_name',
                        'description' => 'Category name',
                        'required' => true,
                    ],
                    [
                        'name' => 'category_description',
                        'description' => 'Category description',
                        'required' => false,
                    ],
                    [
                        'name' => 'article_count',
                        'description' => 'Number of articles in category',
                        'required' => false,
                    ],
                ],
            ],
            [
                'name' => 'classify_article_with_master_tags',
                'description' => 'Suggest tags for an article from a tag library',
                'arguments' => [
                    [
                        'name' => 'article_title',
                        'description' => 'Article title',
                        'required' => true,
                    ],
                    [
                        'name' => 'article_content',
                        'description' => 'Article content or excerpt',
                        'required' => true,
                    ],
                    [
                        'name' => 'library_code',
                        'description' => 'Tag library code (e.g., "general", "topics")',
                        'required' => true,
                    ],
                    [
                        'name' => 'available_tags',
                        'description' => 'Formatted list of available tags',
                        'required' => true,
                    ],
                ],
            ],
        ];
    }
}
