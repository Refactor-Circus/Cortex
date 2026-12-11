import { d as e, n as t } from "./cortex-BFMfjNV4.js";
import { t as n } from "./CortexLoad-IWQzuE-R.js";
import { t as r } from "./CortexPage-CaKTMx-8.js";
import { computed as i, createBlock as a, createElementBlock as o, createElementVNode as s, createTextVNode as c, createVNode as l, defineComponent as u, openBlock as d, toDisplayString as f, unref as p, withCtx as m } from "vue";
import { UBadge as h, UButton as g, UEmpty as _, ULink as v, UTable as y } from "@refactor-circus/atrium/ui";
import { useI18n as b } from "vue-i18n";
// src/pages/concrete-agents/index.vue?vue&type=script&setup=true&lang.ts
var x = {
	key: 1,
	class: "text-muted"
}, S = { class: "flex justify-end gap-2" }, C = /* @__PURE__ */ u({
	__name: "index",
	setup(u) {
		let { t: C } = b(), { data: w, pending: T, failed: E, status: D } = e(async (e) => t(await e.GET("/concrete-agents")).data), O = i(() => w.value ?? []), k = i(() => [
			{
				accessorKey: "name",
				header: C("cortex.agent.name")
			},
			{
				id: "prompt",
				header: C("cortex.agent.prompt")
			},
			{
				id: "tools",
				header: C("cortex.agent.tools")
			},
			{
				id: "actions",
				header: C("cortex.actions"),
				meta: { class: {
					th: "text-right",
					td: "text-right"
				} }
			}
		]);
		return (e, t) => {
			let i = _, u = v, b = h, w = g, A = y;
			return d(), a(r, {
				title: p(C)("cortex.concrete_agents.title"),
				"screen-key": "cortex.concrete-agents",
				description: p(C)("cortex.concrete_agents.description")
			}, {
				default: m(() => [l(n, {
					ready: !p(T),
					failed: p(E),
					status: p(D)
				}, {
					default: m(() => [p(O).length === 0 ? (d(), a(i, {
						key: 0,
						icon: "i-lucide-bot",
						title: p(C)("cortex.concrete_agents.empty"),
						variant: "naked",
						role: "status",
						"data-testid": "cortex-empty"
					}, null, 8, ["title"])) : (d(), a(A, {
						key: 1,
						data: p(O),
						columns: p(k),
						"data-testid": "cortex-concrete-agents"
					}, {
						"name-cell": m(({ row: e }) => [l(u, {
							to: `/cortex/concrete-agents/${e.original.name}`,
							class: "font-medium hover:underline",
							"data-testid": `cortex-agent-${e.original.name}`
						}, {
							default: m(() => [c(f(e.original.name), 1)]),
							_: 2
						}, 1032, ["to", "data-testid"])]),
						"prompt-cell": m(({ row: e }) => [e.original.published_version === null ? (d(), a(b, {
							key: 1,
							color: "neutral",
							variant: "subtle",
							label: p(C)("cortex.versions.from_code"),
							"data-status": "from_code"
						}, null, 8, ["label"])) : (d(), a(b, {
							key: 0,
							color: "success",
							variant: "subtle",
							label: p(C)("cortex.versions.overridden", { version: e.original.published_version }),
							"data-status": "overridden"
						}, null, 8, ["label"]))]),
						"tools-cell": m(({ row: e }) => [e.original.tools_overridden ? (d(), a(b, {
							key: 0,
							color: "success",
							variant: "subtle",
							label: p(C)("cortex.tools.overridden")
						}, null, 8, ["label"])) : (d(), o("span", x, f(p(C)("cortex.tools.count", { count: e.original.tools.length })), 1))]),
						"actions-cell": m(({ row: e }) => [s("div", S, [l(w, {
							size: "xs",
							variant: "outline",
							icon: "i-lucide-pencil",
							to: `/cortex/concrete-agents/${e.original.name}`,
							label: p(C)("cortex.edit")
						}, null, 8, ["to", "label"]), l(w, {
							size: "xs",
							variant: "outline",
							icon: "i-lucide-play",
							to: `/cortex/run?agent=concrete:${e.original.name}`,
							label: p(C)("cortex.run.run"),
							"data-testid": `cortex-run-${e.original.name}`
						}, null, 8, [
							"to",
							"label",
							"data-testid"
						])])]),
						_: 1
					}, 8, ["data", "columns"]))]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				])]),
				_: 1
			}, 8, ["title", "description"]);
		};
	}
});
export { C as default };
