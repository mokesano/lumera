<?xml version="1.0" encoding="{$defaultCharset|escape}"?>
{**
 * plugins/generic/webFeed/templates/siteAtom.tpl
 *
 * [WIZDAM] Atom feed level situs (root /feed/atom): artikel terbit
 * terbaru dari semua jurnal aktif. Data disiapkan oleh
 * WebFeedGatewayPlugin::fetchSite().
 *}
<feed xmlns="http://www.w3.org/2005/Atom">
	<id>{$feedSelfUrl|escape}</id>
	<title>{$siteTitle|strip|escape:"html"}</title>
	<updated>{$feedUpdated|date_format:"%Y-%m-%dT%T%z"|regex_replace:"/00$/":":00"}</updated>

	{if $siteContactName}
		<author>
			<name>{$siteContactName|strip|escape:"html"}</name>
			{if $siteContactEmail}
			<email>{$siteContactEmail|strip|escape:"html"}</email>
			{/if}
		</author>
	{/if}

	<link rel="alternate" href="{$siteUrl|escape}" />
	<link rel="self" type="application/atom+xml" href="{$feedSelfUrl|escape}" />

	<generator uri="https://github.com/mokesano/lumera" version="{$ojsVersion|escape}">Lumera Editorial Workflow</generator>
	<subtitle type="html">{$siteDescription|strip|escape:"html"}</subtitle>

	{foreach from=$feedItems item=feedItem}
		{assign var=article value=$feedItem.article}
		{assign var=itemJournal value=$feedItem.journal}
		<entry>
			<id>{$feedItem.url|escape}</id>
			<title>{$article->getLocalizedTitle()|strip|escape:"html"}</title>
			<updated>{$article->getLastModified()|date_format:"%Y-%m-%dT%T%z"|regex_replace:"/00$/":":00"}</updated>

			{foreach from=$article->getAuthors() item=author}
				<author>
					<name>{$author->getFullName()|strip|escape:"html"}</name>
				</author>
			{/foreach}

			<link rel="alternate" href="{$feedItem.url|escape}" />
			<category term="{$itemJournal->getPath()|escape}" label="{$itemJournal->getLocalizedTitle()|strip|escape:"html"}" />

			{if $article->getLocalizedAbstract()}
				<summary type="html" xml:base="{$feedItem.url|escape}">{$article->getLocalizedAbstract()|strip|escape:"html"}</summary>
			{/if}

			{if $article->getDatePublished()}
				<published>{$article->getDatePublished()|date_format:"%Y-%m-%dT%T%z"|regex_replace:"/00$/":":00"}</published>
			{/if}

			<rights>{translate|escape key="submission.copyrightStatement" copyrightYear=$article->getCopyrightYear() copyrightHolder=$article->getLocalizedCopyrightHolder()}</rights>
		</entry>
	{/foreach}
</feed>
