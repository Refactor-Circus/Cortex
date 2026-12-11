import { d as e, n as t } from "./cortex-BFMfjNV4.js";
import { t as n } from "./CortexLoad-IWQzuE-R.js";
import { t as r } from "./CortexPage-CaKTMx-8.js";
import { computed as i, createBlock as a, createCommentVNode as o, createElementVNode as s, createVNode as c, defineComponent as l, openBlock as u, toDisplayString as d, unref as f, withCtx as p } from "vue";
import { UBadge as m, UButton as h, UEmpty as g, UTable as _ } from "@refactor-circus/atrium/ui";
import { useI18n as v } from "vue-i18n";
// src/pages/servers/index.vue?vue&type=script&setup=true&lang.ts
var y = ["data-testid"], b = { class: "flex flex-wrap items-center gap-2" }, x = /* @__PURE__ */ l({
	__name: "index",
	setup(l) {
		let { t: x } = v(), { data: S, pending: C, failed: w, status: T } = e(async (e) => t(await e.GET("/servers")).data), E = i(() => S.value ?? []), D = i(() => [
			{
				accessorKey: "name",
				header: x("cortex.agent.name")
			},
			{
				id: "tools",
				header: x("cortex.agent.tools")
			},
			{
				id: "actions",
				header: x("cortex.actions"),
				meta: { class: {
					th: "text-right",
					td: "text-right"
				} }
			}
		]);
		return (e, t) => {
			let i = g, l = m, v = h, S = _;
			return u(), a(r, {
				title: f(x)("cortex.servers.title"),
				"screen-key": "cortex.servers"
			}, {
				default: p(() => [c(n, {
					ready: !f(C),
					failed: f(w),
					status: f(T)
				}, {
					default: p(() => [f(E).length === 0 ? (u(), a(i, {
						key: 0,
						icon: "i-lucide-server",
						title: f(x)("cortex.servers.empty"),
						variant: "naked",
						role: "status",
						"data-testid": "cortex-empty"
					}, null, 8, ["title"])) : (u(), a(S, {
						key: 1,
						data: f(E),
						columns: f(D),
						"data-testid": "cortex-servers"
					}, {
						"name-cell": p(({ row: e }) => [s("code", {
							class: "text-xs",
							"data-testid": `cortex-server-${e.original.name}`
						}, d(e.original.name), 9, y)]),
						"tools-cell": p(({ row: e }) => [s("div", b, [
							s("span", null, d(f(x)("cortex.tools.count", { count: e.original.tools.length })), 1),
							e.original.tools_overridden ? (u(), a(l, {
								key: 0,
								color: "success",
								variant: "subtle",
								label: f(x)("cortex.tools.overridden")
							}, null, 8, ["label"])) : o("", !0),
							e.original.missing_tools.length ? (u(), a(l, {
								key: 1,
								color: "warning",
								variant: "subtle",
								label: f(x)("cortex.servers.missing_tools", { tools: e.original.missing_tools.join(", ") }),
								"data-testid": "cortex-missing-tools"
							}, null, 8, ["label"])) : o("", !0)
						])]),
						"actions-cell": p(({ row: e }) => [c(v, {
							size: "xs",
							variant: "outline",
							icon: "i-lucide-file-text",
							to: `/cortex/servers/${e.original.name}/instructions`,
							label: f(x)("cortex.servers.edit_instructions"),
							"data-testid": `cortex-instructions-${e.original.name}`
						}, null, 8, [
							"to",
							"label",
							"data-testid"
						])]),
						_: 1
					}, 8, ["data", "columns"]))]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				])]),
				_: 1
			}, 8, ["title"]);
		};
	}
});
export { x as default };
