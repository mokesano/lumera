{**
 * templates/admin/leadership/positions.tpl
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * Katalog jabatan kustom (Founder, Co-Founder, CEO, ...) untuk halaman
 * Leadership Penerbit. Jabatan dipasangkan ke orang dari halaman anggota
 * item besar. Urutan di sini = urutan jabatan saat ditampilkan.
 *}
{strip}
	{assign var="pageTitle" value="admin.leadership.positions"}
	{assign var="pageId" value="admin.leadership.positions"}
	{assign var="pageDisplayed" value="site"}
	{include file="common/header.tpl"}
{/strip}

<script type="text/javascript">
	{literal}
		$(document).ready(function() { setupTableDND("#dragTable", "moveLeadershipPosition"); });
	{/literal}
</script>

<p class="instruct">{translate key="admin.leadership.positions.description"}</p>

<ul class="menu">
	<li><a href="{url op="leadership"}">{translate key="admin.leadership.groups"}</a></li>
	<li class="current"><a href="{url op="leadershipPositions"}">{translate key="admin.leadership.positions"}</a></li>
</ul>

<div id="leadershipPositions">
<table width="100%" class="listing" id="dragTable">
	<tr><td colspan="4" class="headseparator">&nbsp;</td></tr>
	<tr class="heading" valign="bottom">
		<td width="5%">&nbsp;</td>
		<td width="50%">{translate key="admin.leadership.positionTitle"}</td>
		<td width="20%">{translate key="admin.leadership.holderCount"}</td>
		<td width="25%">{translate key="common.action"}</td>
	</tr>
	{foreach from=$positions item=row}
		{assign var="position" value=$row.group}
		<tr valign="top" id="leadershipposition-{$position->getId()}" class="data">
			<td class="drag">&nbsp;</td>
			<td class="drag">{$position->getLocalizedTitle()|escape}</td>
			<td class="drag">{$row.holderCount}</td>
			<td>
				<a href="{url op="editLeadershipPosition" path=$position->getId()}" class="action">{translate key="common.edit"}</a>&nbsp;|&nbsp;<a href="{url op="deleteLeadershipPosition" path=$position->getId()}" onclick="return confirm('{translate|escape:"jsparam" key="admin.leadership.positions.confirmDelete"}')" class="action">{translate key="common.delete"}</a>&nbsp;|&nbsp;<a href="{url op="moveLeadershipPosition" d=u id=$position->getId()}">&uarr;</a>&nbsp;<a href="{url op="moveLeadershipPosition" d=d id=$position->getId()}">&darr;</a>
			</td>
		</tr>
	{foreachelse}
		<tr><td colspan="4" class="nodata">{translate key="admin.leadership.positions.none"}</td></tr>
	{/foreach}
	<tr><td colspan="4" class="endseparator">&nbsp;</td></tr>
</table>

<input type="button" value="{translate key="admin.leadership.positions.create"}" class="button" onclick="document.location.href='{url op="createLeadershipPosition" escape=false}'" />
</div>

{include file="common/footer.tpl"}
