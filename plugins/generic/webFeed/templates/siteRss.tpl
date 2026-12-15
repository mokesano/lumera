<?xml version="1.0" encoding="{$defaultCharset|escape}"?>
{**
 * plugins/generic/webFeed/templates/siteRss.tpl
 *
 * [WIZDAM] RSS 1.0 (RDF) feed level situs (root /feed/rss): artikel terbit
 * terbaru dari semua jurnal aktif. Data disiapkan oleh
 * WebFeedGatewayPlugin::fetchSite().
 *}
<rdf:RDF
	xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"
	xmlns="http://purl.org/rss/1.0/"
	xmlns:dc="http://purl.org/dc/elements/1.1/"
	xmlns:prism="http://prismstandard.org/namespaces/1.2/basic/"
	xmlns:cc="http://web.resource.org/cc/">

	<channel rdf:about="{$siteUrl|escape}">
		<title>{$siteTitle|strip|escape:"html"}</title>
		<link>{$siteUrl|escape}</link>
		<description>{$siteDescription|strip|escape:"html"}</description>

		<dc:publisher>{$siteTitle|strip|escape:"html"}</dc:publisher>
		{if $siteLocale}
			<dc:language>{$siteLocale|replace:'_':'-'|strip|escape:"html"}</dc:language>
		{/if}

		<items>
			<rdf:Seq>
			{foreach from=$feedItems item=feedItem}
				<rdf:li rdf:resource="{$feedItem.url|escape}"/>
			{/foreach}
			</rdf:Seq>
		</items>
	</channel>

{foreach from=$feedItems item=feedItem}
	{assign var=article value=$feedItem.article}
	{assign var=itemJournal value=$feedItem.journal}
	{assign var=itemIssue value=$feedItem.issue}
		<item rdf:about="{$feedItem.url|escape}">
			<title>{$article->getLocalizedTitle()|strip|escape:"html"}</title>
			<link>{$feedItem.url|escape}</link>

			{if $article->getLocalizedAbstract()}
				<description>{$article->getLocalizedAbstract()|strip|escape:"html"}</description>
			{/if}

			{foreach from=$article->getAuthors() item=author}
				<dc:creator>{$author->getFullName()|strip|escape:"html"}</dc:creator>
			{/foreach}

			<dc:source>{$itemJournal->getLocalizedTitle()|strip|escape:"html"}</dc:source>
			<prism:publicationName>{$itemJournal->getLocalizedTitle()|strip|escape:"html"}</prism:publicationName>
			{if $feedItem.issn}
				<prism:issn>{$feedItem.issn|escape}</prism:issn>
			{/if}

			<dc:rights>
				{translate|escape key="submission.copyrightStatement" copyrightYear=$article->getCopyrightYear() copyrightHolder=$article->getLocalizedCopyrightHolder()}
				{$article->getLicenseURL()|escape}
			</dc:rights>
			{if $feedItem.isOpen}
				<cc:license rdf:resource="{$article->getLicenseURL()|escape}" />
			{else}
				<cc:license></cc:license>
			{/if}

			{if $article->getDatePublished()}
				<dc:date>{$article->getDatePublished()|date_format:"%Y-%m-%d"}</dc:date>
				<prism:publicationDate>{$article->getDatePublished()|date_format:"%Y-%m-%d"}</prism:publicationDate>
			{/if}
			{if $itemIssue}
				{if $itemIssue->getVolume()}<prism:volume>{$itemIssue->getVolume()|escape}</prism:volume>{/if}
				{if $itemIssue->getNumber()}<prism:number>{$itemIssue->getNumber()|escape}</prism:number>{/if}
			{/if}

			{if $article->getPages()}
				{if $article->getStartingPage()}
					<prism:startingPage>{$article->getStartingPage()|escape}</prism:startingPage>
				{/if}
				{if $article->getEndingPage()}
					<prism:endingPage>{$article->getEndingPage()|escape}</prism:endingPage>
				{/if}
			{/if}

			{if $article->getPubId('doi')}
				<prism:doi>{$article->getPubId('doi')|escape}</prism:doi>
			{/if}
		</item>
{/foreach}

</rdf:RDF>
