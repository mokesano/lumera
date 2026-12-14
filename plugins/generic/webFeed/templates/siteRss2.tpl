<?xml version="1.0" encoding="{$defaultCharset|escape}"?>
{**
 * plugins/generic/webFeed/templates/siteRss2.tpl
 *
 * [WIZDAM] RSS 2.0 feed level situs (root /feed/rss2): artikel terbit
 * terbaru dari semua jurnal aktif. Data disiapkan oleh
 * WebFeedGatewayPlugin::fetchSite().
 *}
<rss version="2.0" xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:cc="http://web.resource.org/cc/" xmlns:atom="http://www.w3.org/2005/Atom">
	<channel>
		<title>{$siteTitle|strip|escape:"html"}</title>
		<link>{$siteUrl|escape}</link>
		<description>{$siteDescription|strip|escape:"html"}</description>
		<atom:link href="{$feedSelfUrl|escape}" rel="self" type="application/rss+xml" />

		{if $siteLocale}
			<language>{$siteLocale|replace:'_':'-'|strip|escape:"html"}</language>
		{/if}
		{if $siteContactEmail}
			<managingEditor>{$siteContactEmail|strip|escape:"html"}{if $siteContactName} ({$siteContactName|strip|escape:"html"}){/if}</managingEditor>
		{/if}
		<pubDate>{$feedUpdated|date_format:"%a, %d %b %Y %T %z"}</pubDate>

		<generator>Lumera {$ojsVersion|escape}</generator>
		<docs>http://blogs.law.harvard.edu/tech/rss</docs>
		<ttl>60</ttl>

		{foreach from=$feedItems item=feedItem}
			{assign var=article value=$feedItem.article}
			{assign var=itemJournal value=$feedItem.journal}
			<item>
				<title>{$article->getLocalizedTitle()|strip|escape:"html"}</title>
				<link>{$feedItem.url|escape}</link>
				<description>{$article->getLocalizedAbstract()|strip|escape:"html"}</description>

				<author>{$article->getAuthorString()|escape:"html"}</author>
				<category>{$itemJournal->getLocalizedTitle()|strip|escape:"html"}</category>
				<source url="{$itemJournal->getUrl()|escape}">{$itemJournal->getLocalizedTitle()|strip|escape:"html"}</source>

				<dc:rights>
					{translate|escape key="submission.copyrightStatement" copyrightYear=$article->getCopyrightYear() copyrightHolder=$article->getLocalizedCopyrightHolder()}
					{$article->getLicenseURL()|escape}
				</dc:rights>
				{if $feedItem.isOpen}
					<cc:license rdf:resource="{$article->getLicenseURL()|escape}" />
				{else}
					<cc:license></cc:license>
				{/if}
				<guid isPermaLink="true">{$feedItem.url|escape}</guid>
				{if $article->getDatePublished()}
					<pubDate>{$article->getDatePublished()|date_format:"%a, %d %b %Y %T %z"}</pubDate>
				{/if}
			</item>
		{/foreach}
	</channel>
</rss>
