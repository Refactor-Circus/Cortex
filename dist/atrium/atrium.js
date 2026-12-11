import { c as e, f as t, i as n, m as r, o as i, p as a, r as o, s } from "./chunks/cortex-DiuHYYcF.js";
import { t as c } from "./chunks/CortexLoad-IWQzuE-R.js";
import { t as l } from "./chunks/CortexActionError-DmjbkhnA.js";
import { AtriumNoAccess as u, atriumRouter as d, defineAtriumModule as f, hasAtriumRouter as p, integrationData as m, mergeAtriumMessages as h, useAtriumI18n as g, useAtriumIntegration as _ } from "@refactor-circus/atrium";
import { Fragment as v, computed as y, createBlock as b, createCommentVNode as x, createElementBlock as S, createElementVNode as C, createVNode as w, defineComponent as T, isRef as E, openBlock as D, ref as O, renderList as k, toDisplayString as A, unref as j, withCtx as M } from "vue";
import { UAlert as N, UBadge as P, UButton as F, UCard as I, UEmpty as ee, UForm as te, UFormField as ne, UInput as re, USkeleton as L } from "@refactor-circus/atrium/ui";
import { useI18n as R } from "vue-i18n";
// src/components/CortexSettingsPanel.vue?vue&type=script&setup=true&lang.ts
var z = { "data-testid": "cortex-settings-panel" }, B = { class: "flex flex-col gap-4" }, V = { class: "grid gap-4 sm:grid-cols-2 lg:grid-cols-4" }, H = { class: "text-sm text-muted" }, U = { class: "text-2xl font-semibold" }, W = { class: "font-medium" }, G = /* @__PURE__ */ T({
	__name: "CortexSettingsPanel",
	props: { data: {} },
	setup(e) {
		let { t } = R(), { data: n, pending: r, failed: i, status: s } = a(async (e) => o(await e.GET("/settings-summary")).data), l = y(() => n.value ? [
			{
				key: "providers",
				label: t("cortex.settings.providers"),
				value: n.value.providers.length
			},
			{
				key: "tools",
				label: t("cortex.settings.tools"),
				value: n.value.tool_count
			},
			{
				key: "agents",
				label: t("cortex.settings.concrete_agents"),
				value: n.value.agent_count
			},
			{
				key: "servers",
				label: t("cortex.settings.servers"),
				value: n.value.server_count
			}
		] : []);
		return (e, a) => {
			let o = I, u = P;
			return D(), S("div", z, [w(c, {
				ready: !j(r) && j(n) !== null,
				failed: j(i),
				status: j(s)
			}, {
				default: M(() => [C("div", B, [C("div", V, [(D(!0), S(v, null, k(j(l), (e) => (D(), b(o, {
					key: e.key,
					"data-testid": `cortex-stat-${e.key}`
				}, {
					default: M(() => [C("p", H, A(e.label), 1), C("p", U, A(e.value), 1)]),
					_: 2
				}, 1032, ["data-testid"]))), 128))]), w(o, null, {
					header: M(() => [C("h3", W, A(j(t)("cortex.settings.cache")), 1)]),
					default: M(() => [w(u, {
						color: j(n)?.cache_enabled ? "success" : "neutral",
						variant: "subtle",
						label: j(n)?.cache_enabled ? j(t)("cortex.settings.enabled") : j(t)("cortex.settings.disabled"),
						"data-status": j(n)?.cache_enabled ? "enabled" : "disabled",
						"data-testid": "cortex-cache"
					}, null, 8, [
						"color",
						"label",
						"data-status"
					])]),
					_: 1
				})])]),
				_: 1
			}, 8, [
				"ready",
				"failed",
				"status"
			])]);
		};
	}
});
// src/components/hooks/hooks.ts
function K(e) {
	return typeof e == "number" && Number.isFinite(e) ? String(e) : typeof e == "string" && e !== "" ? e : null;
}
function q(e) {
	return typeof e == "string" && e !== "" ? e : null;
}
function J(e, t) {
	let n = q(e.owner_type), r = K(t);
	return n && r ? {
		type: n,
		id: r
	} : null;
}
// src/components/hooks/CortexRedirectDomains.vue?vue&type=script&setup=true&lang.ts
var Y = { class: "min-w-0" }, ie = {
	class: "font-medium",
	"data-testid": "hooks-redirect-domains-title"
}, ae = {
	class: "mt-1 text-sm text-muted",
	"data-testid": "hooks-redirect-domains-description"
}, oe = {
	key: 1,
	class: "divide-y divide-default text-sm"
}, se = ["data-testid"], ce = { class: "truncate text-xs" }, X = /* @__PURE__ */ T({
	__name: "CortexRedirectDomains",
	props: {
		data: {},
		record: {}
	},
	setup(e) {
		let n = e, { t: r } = R(), i = t(), s = i.busy, c = y(() => J(n.data, n.record)), d = O(""), { client: f, data: p, pending: m, failed: h, status: g, reload: _ } = a(async (e) => c.value ? o(await e.GET("/redirect-domains", { params: { query: {
			owner_type: c.value.type,
			owner_id: c.value.id
		} } })).data : []), T = y(() => p.value ?? []);
		async function P() {
			let e = c.value;
			f && e && await i.run(async () => o(await f.POST("/redirect-domains", { body: {
				domain: d.value,
				owner_type: e.type,
				owner_id: e.id
			} }))) && (d.value = "", await _());
		}
		async function z(e) {
			f && await i.run(async () => o(await f.DELETE("/redirect-domains/{domain}", { params: { path: { domain: e.id } } }))) && await _();
		}
		return (e, t) => {
			let n = u, a = N, o = L, p = ee, _ = F, y = re, O = ne, R = te, B = I;
			return j(c) && j(f) ? (D(), b(B, {
				key: 0,
				ui: { body: "space-y-3" },
				"data-testid": "hooks-redirect-domains"
			}, {
				header: M(() => [C("div", Y, [C("h3", ie, A(j(r)("hooks.redirect_domains.title")), 1), C("p", ae, A(j(r)("hooks.redirect_domains.description")), 1)])]),
				default: M(() => [j(g) === 403 ? (D(), b(n, {
					key: 0,
					compact: ""
				})) : j(h) ? (D(), b(a, {
					key: 1,
					color: "error",
					variant: "subtle",
					title: j(r)("hooks.redirect_domains.load_failed"),
					"data-testid": "hooks-redirect-domains-failed"
				}, null, 8, ["title"])) : j(m) ? (D(), b(o, {
					key: 2,
					class: "h-16"
				})) : (D(), S(v, { key: 3 }, [
					w(l, {
						forbidden: j(i).forbidden.value,
						message: j(i).message.value
					}, null, 8, ["forbidden", "message"]),
					j(T).length === 0 ? (D(), b(p, {
						key: 0,
						icon: "i-lucide-globe",
						title: j(r)("hooks.redirect_domains.empty"),
						size: "xs",
						variant: "naked",
						ui: { root: "py-6" },
						role: "status",
						"data-testid": "hooks-redirect-domains-empty"
					}, null, 8, ["title"])) : (D(), S("ul", oe, [(D(!0), S(v, null, k(j(T), (e) => (D(), S("li", {
						key: e.id,
						class: "flex items-center justify-between gap-2 py-2",
						"data-testid": `hooks-redirect-domain-${e.id}`
					}, [C("code", ce, A(e.domain), 1), w(_, {
						size: "xs",
						color: "neutral",
						variant: "ghost",
						icon: "i-lucide-trash",
						label: j(r)("hooks.redirect_domains.remove"),
						loading: j(s),
						"data-testid": `hooks-remove-redirect-domain-${e.id}`,
						onClick: (t) => z(e)
					}, null, 8, [
						"label",
						"loading",
						"data-testid",
						"onClick"
					])], 8, se))), 128))])),
					w(R, {
						class: "flex flex-wrap items-start gap-2",
						"data-testid": "hooks-add-redirect-domain-form",
						onSubmit: P
					}, {
						default: M(() => [w(O, {
							label: j(r)("hooks.redirect_domains.domain"),
							error: j(i).error("domain"),
							class: "min-w-48 flex-1",
							required: ""
						}, {
							default: M(() => [w(y, {
								modelValue: j(d),
								"onUpdate:modelValue": t[0] ||= (e) => E(d) ? d.value = e : null,
								placeholder: "https://claude.ai",
								class: "w-full",
								"data-testid": "hooks-redirect-domain"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label", "error"]), w(_, {
							type: "submit",
							icon: "i-lucide-plus",
							label: j(r)("hooks.redirect_domains.add"),
							loading: j(s),
							class: "mt-field-label",
							"data-testid": "hooks-add-redirect-domain"
						}, null, 8, ["label", "loading"])]),
						_: 1
					})
				], 64))]),
				_: 1
			})) : x("", !0);
		};
	}
}), le = { cortex: {
	actions: "Actions",
	edit: "Edit",
	delete: "Delete",
	previous: "Previous page",
	next: "Next page",
	page: "Page {page} of {last}",
	state: {
		invalid_owner: "This link names an owner Cortex cannot look up: give both an owner type (without \":\") and an owner id.",
		not_found: "Not found.",
		load_failed: "Cortex could not be reached.",
		action_forbidden: "You may not do that."
	},
	agent: {
		name: "Name",
		slug: "Slug",
		slug_hint: "Letters, numbers, dashes and underscores. This cannot be changed later.",
		description: "Description",
		prompt: "Prompt",
		prompt_hint: "Saving a changed prompt adds a new version and publishes it. Earlier versions can be republished below.",
		provider: "Provider",
		provider_default: "Default",
		model: "Model",
		settings: "Settings",
		temperature: "Temperature",
		max_steps: "Max steps",
		max_tokens: "Max tokens",
		top_p: "Top p",
		tools: "Tools",
		sub_agents: "Sub-agents",
		concrete_sub_agents: "Concrete sub-agents",
		save: "Save agent",
		cancel: "Cancel"
	},
	virtual_agents: {
		title: "Virtual agents",
		new: "New virtual agent",
		empty: "No virtual agents yet.",
		confirm_delete: "Are you sure? This cannot be undone."
	},
	owner: {
		owner: "Owner",
		filter: "Owner filter",
		unowned: "Unowned",
		any: "Any owner",
		specific: "A specific owner",
		type: "Owner type",
		id: "Owner id",
		apply: "Show"
	},
	concrete_agents: {
		title: "Concrete agents",
		description: "Agents defined in code. Their prompt and tools can be overridden here.",
		empty: "No concrete agents are registered.",
		not_overridable: "This agent does not support overrides, so its prompt cannot be overridden here."
	},
	tools: {
		title: "Tools",
		empty: "No tools match.",
		search: "Search tools",
		selected_only: "Selected only",
		selected: "{count} selected",
		all_tags: "All tags",
		tags: "Tags",
		description: "Description",
		description_title: "Description of {tool}",
		edit_description: "Description",
		overridden: "Overridden",
		count: "Tools: {count}",
		save: "Save tools",
		restore: "Use the tools declared in code",
		confirm_restore: "Use the tools declared in code again? The saved tool list is removed."
	},
	servers: {
		title: "Servers",
		empty: "No MCP servers are registered.",
		instructions: "Instructions",
		instructions_title: "Instructions of {server}",
		edit_instructions: "Instructions and tools",
		missing_tools: "Missing: {tools}",
		confirm_empty: "Serve no tools",
		confirm_empty_needed: "Check \"Serve no tools\" to save with no tool checked: the server then serves no tools at all."
	},
	virtual_servers: {
		title: "Virtual servers",
		description: "MCP servers defined here: each exposes the tools, virtual agents and concrete agents you pick, with published instructions.",
		new: "New virtual server",
		empty: "No virtual servers yet.",
		name: "Name",
		slug: "Slug",
		slug_hint: "Letters, numbers, dashes and underscores. This cannot be changed later.",
		description_field: "Description",
		id: "Server id",
		id_hint: "MCP clients connect to the virtual MCP route with this id.",
		instructions: "Instructions",
		entries: "Entries",
		entry_count: "{tools} tools, {agents} agents",
		tools: "Tools",
		virtual_agents: "Virtual agents",
		concrete_agents: "Concrete agents",
		missing: "{count} stale",
		missing_title: "Some entries no longer resolve and are not served",
		missing_hint: "Uncheck them and save to remove them from the server.",
		missing_marker: "{entry} (missing)",
		missing_list: "{list}: {entries}",
		save: "Save server",
		cancel: "Cancel",
		history: "History",
		history_title: "History of {server}",
		history_hint: "Every change to this server and its instructions, as Cortex's audit log recorded it."
	},
	versions: {
		title: "Versions",
		none: "No versions yet.",
		published: "Published",
		overridden: "Overridden (v{version})",
		from_code: "From code",
		override_hint: "The published override replaces what is declared in code.",
		no_override_hint: "No override exists, so the value declared in code is used.",
		view: "View",
		hide: "Hide",
		publish: "Publish",
		new: "New version",
		content: "Content",
		publish_now: "Publish it now",
		add: "Save version",
		remove: "Remove override",
		confirm_remove: "Remove the override? The value declared in code is used again."
	},
	redirect_domains: {
		title: "Redirect domains",
		description: "Every origin MCP clients may register OAuth redirect URIs on: global ones added here, and those organizations and users add. Each user still approves the client.",
		add: "Add domain",
		domain: "Domain",
		domain_hint: "A host, origin or full redirect URL; only the origin is kept. A bare host is taken as https.",
		source: "Source",
		global: "Global",
		created: "Created",
		remove: "Remove",
		empty: "No redirect domains yet."
	},
	run: {
		title: "Run agent",
		run: "Run",
		none: "There are no agents you may run.",
		agent: "Agent",
		select_agent: "Select an agent",
		input: "Input",
		response: "Response",
		usage: "Usage"
	},
	settings: {
		providers: "Providers",
		tools: "Registered tools",
		concrete_agents: "Concrete agents",
		servers: "MCP servers",
		cache: "Cache",
		enabled: "Enabled",
		disabled: "Disabled"
	},
	search: {
		virtual_agent: "Virtual agent",
		concrete_agent: "Concrete agent"
	}
} }, ue = { hooks: { redirect_domains: {
	title: "Redirect domains",
	description: "The OAuth redirect domains this record's MCP clients may use.",
	empty: "No redirect domains yet.",
	domain: "Domain",
	add: "Add domain",
	remove: "Remove",
	load_failed: "The redirect domains could not be loaded."
} } }, de = [
	{
		path: "/cortex/concrete-agents/:agent",
		name: "cortex-concrete-agents-agent",
		component: () => import("./chunks/_agent_-CIBCvGCn.js")
	},
	{
		path: "/cortex/concrete-agents",
		name: "cortex-concrete-agents",
		component: () => import("./chunks/concrete-agents-BG6nhbNj.js")
	},
	{
		path: "/cortex/redirect-domains",
		name: "cortex-redirect-domains",
		component: () => import("./chunks/redirect-domains-D0IRqRd_.js")
	},
	{
		path: "/cortex/run",
		name: "cortex-run",
		component: () => import("./chunks/run-B2x4NGiH.js")
	},
	{
		path: "/cortex/servers/:server/instructions",
		name: "cortex-servers-server-instructions",
		component: () => import("./chunks/instructions-SYz0lrnz.js")
	},
	{
		path: "/cortex/servers",
		name: "cortex-servers",
		component: () => import("./chunks/servers-D3cjkdK8.js")
	},
	{
		path: "/cortex/tools/:tool/description",
		name: "cortex-tools-tool-description",
		component: () => import("./chunks/description-CdVzNsEu.js")
	},
	{
		path: "/cortex/tools",
		name: "cortex-tools",
		component: () => import("./chunks/tools-D_Kv7rFp.js")
	},
	{
		path: "/cortex/virtual-agents/:slug",
		name: "cortex-virtual-agents-slug",
		component: () => import("./chunks/_slug_-Bk_FbXiM.js")
	},
	{
		path: "/cortex/virtual-agents/create",
		name: "cortex-virtual-agents-create",
		component: () => import("./chunks/create-BnXFYqqh.js")
	},
	{
		path: "/cortex/virtual-agents",
		name: "cortex-virtual-agents",
		component: () => import("./chunks/virtual-agents-BqRK_2rJ.js")
	},
	{
		path: "/cortex/virtual-servers/:slug/history",
		name: "cortex-virtual-servers-slug-history",
		component: () => import("./chunks/history-CZSuQl1e.js")
	},
	{
		path: "/cortex/virtual-servers/:slug",
		name: "cortex-virtual-servers-slug",
		component: () => import("./chunks/_slug_-FgvBlBCt.js")
	},
	{
		path: "/cortex/virtual-servers/create",
		name: "cortex-virtual-servers-create",
		component: () => import("./chunks/create-BOwu5ZKg.js")
	},
	{
		path: "/cortex/virtual-servers",
		name: "cortex-virtual-servers",
		component: () => import("./chunks/virtual-servers-Jh21tzsv.js")
	}
], Z = {
	"cortex.virtual-agents": "cortex-virtual-agents",
	"cortex.virtual-agent-create": "cortex-virtual-agents-create",
	"cortex.virtual-agent": "cortex-virtual-agents-slug",
	"cortex.concrete-agents": "cortex-concrete-agents",
	"cortex.concrete-agent": "cortex-concrete-agents-agent",
	"cortex.tools": "cortex-tools",
	"cortex.tool-description": "cortex-tools-tool-description",
	"cortex.servers": "cortex-servers",
	"cortex.server-instructions": "cortex-servers-server-instructions",
	"cortex.redirect-domains": "cortex-redirect-domains",
	"cortex.run": "cortex-run",
	"cortex.virtual-servers": "cortex-virtual-servers",
	"cortex.virtual-server-create": "cortex-virtual-servers-create",
	"cortex.virtual-server": "cortex-virtual-servers-slug",
	"cortex.virtual-server-history": "cortex-virtual-servers-slug-history"
};
function Q(t) {
	return t.type === "concrete_agent" ? `/cortex/concrete-agents/${encodeURIComponent(t.key)}` : r(t.key, e(t));
}
function fe() {
	return p() ? d().currentRoute.value.query : {};
}
async function $(t, { limit: r }) {
	let { client: a } = _("cortex"), { t: o } = g(), { owner: c } = i(fe());
	if (!a) return [];
	let l = await n(a, c);
	return m(await a.GET("/search", { params: { query: {
		q: t,
		...l
	} } })).data.slice(0, r).map((t) => ({
		title: t.name,
		subtitle: [t.type === "concrete_agent" ? o("cortex.search.concrete_agent") : o("cortex.search.virtual_agent"), s(e(t))].filter((e) => e !== "").join(" · "),
		icon: t.type === "concrete_agent" ? "i-lucide-cpu" : "i-lucide-sparkles",
		group: null,
		link: {
			path: Q(t),
			external: !1
		}
	}));
}
var pe = f({
	key: "cortex",
	routes: de,
	screens: Z,
	extensions: {
		"cortex.mcp": X,
		"cortex.redirect-domains": X
	},
	settingsPanels: { cortex: G },
	searchSources: { cortex: $ },
	messages: { en: h(le, ue) }
});
export { Q as cortexAgentPath, pe as default, Z as screens, $ as searchCortex };
