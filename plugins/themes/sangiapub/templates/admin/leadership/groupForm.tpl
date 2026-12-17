{**
 * templates/admin/leadership/groupForm.tpl
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * Form judul untuk item besar Leadership maupun jabatan (PublisherGroupForm).
 *}
{strip}
	{assign var="pageId" value="admin.leadership.groupForm"}
	{assign var="pageCrumbTitle" value=$pageTitle}
	{assign var="pageDisplayed" value="site"}
	{include file="common/header.tpl"}
{/strip}

<div id="leadershipGroupFormDiv">
{if $group && !$isPosition}
	<ul class="menu">
		<li class="current"><a href="{url op=$editOp path=$group->getId()}">{translate key="admin.leadership.groups.edit"}</a></li>
		<li><a href="{url op="leadershipMembers" path=$group->getId()}">{translate key="admin.leadership.members"}</a></li>
	</ul>
{/if}

<form id="leadershipGroupForm" method="post" action="{url op=$updateOp}">
	<input value="{$csrfToken|escape}" name="csrfToken" type="hidden" />
	{if $group}
		<input type="hidden" name="groupId" value="{$group->getId()}" />
	{/if}

	{include file="common/formErrors.tpl"}
	<table class="data" width="100%">
		{if count($formLocales) > 1}
			<tr valign="top">
				<td width="20%" class="label">{fieldLabel name="formLocale" key="form.formLanguage"}</td>
				<td width="80%" class="value">
					{if $group}{url|assign:"groupFormUrl" op=$editOp path=$group->getId() escape=false}
					{else}{url|assign:"groupFormUrl" op=$createOp escape=false}
					{/if}
					{form_language_chooser form="leadershipGroupForm" url=$groupFormUrl}
					<span class="instruct">{translate key="form.formLanguage.description"}</span>
				</td>
			</tr>
		{/if}
		<tr valign="top">
			<td width="20%" class="label">{if $isPosition}{fieldLabel name="title" required="true" key="admin.leadership.positionTitle"}{else}{fieldLabel name="title" required="true" key="admin.leadership.groupTitle"}{/if}</td>
			<td width="80%" class="value">
				<input type="text" name="title[{$formLocale|escape}]" value="{$title[$formLocale]|escape}" size="40" maxlength="120" id="title" class="textField" />
				{if $isCore}<br/><span class="instruct">{translate key="admin.leadership.coreGroup.description"}</span>{/if}
			</td>
		</tr>
	</table>
	<p>
		<input type="submit" value="{translate key="common.save"}" class="button defaultButton" />
		<input type="button" value="{translate key="common.cancel"}" class="button" onclick="document.location.href='{url op=$cancelOp escape=false}'" />
	</p>
</form>
<p><span class="formRequired">{translate key="common.requiredField"}</span></p>
</div>

{include file="common/footer.tpl"}
