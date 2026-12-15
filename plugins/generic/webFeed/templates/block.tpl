{**
 * plugins/generic/webFeed/templates/block.tpl
 *
 * Copyright (c) 2017-2026 Sangia Lumera Publishing.
 * Copyright (c) 2024-2026 Rochmady and Code Lumera Team.
 * Distributed under the GNU GPL v3.
 *
 * Feed plugin navigation sidebar.
 *
 *}
<div class="block" id="sidebarWebFeed">
	<span class="blockTitle">{translate key="journal.currentIssue"}</span>
	<a href="{url page="feed" op="atom"}">
	<img src="{$baseUrl}/plugins/generic/webFeed/templates/images/atom10_logo.gif" alt="{translate key="plugins.generic.webfeed.atom.altText"}" border="0" /></a>
	<br />
	<a href="{url page="feed" op="rss2"}">
	<img src="{$baseUrl}/plugins/generic/webFeed/templates/images/rss20_logo.gif" alt="{translate key="plugins.generic.webfeed.rss2.altText"}" border="0" /></a>
	<br />
	<a href="{url page="feed" op="rss"}">
	<img src="{$baseUrl}/plugins/generic/webFeed/templates/images/rss10_logo.gif" alt="{translate key="plugins.generic.webfeed.rss1.altText"}" border="0" /></a>
</div>
