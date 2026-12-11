import { p as e, r as t } from "./cortex-DiuHYYcF.js";
import { t as n } from "./CortexLoad-IWQzuE-R.js";
import { t as r } from "./CortexPage-CaKTMx-8.js";
import { Fragment as i, computed as a, createBlock as o, createElementBlock as s, createElementVNode as c, createVNode as l, defineComponent as u, isRef as d, openBlock as f, ref as p, renderList as m, toDisplayString as h, unref as g, watch as _, withCtx as v } from "vue";
import { UBadge as y, UButton as b, UEmpty as x, UInput as S, UTable as C } from "@refactor-circus/atrium/ui";
import { useI18n as w } from "vue-i18n";
import { useRoute as T, useRouter as E } from "vue-router";
// src/pages/tools/index.vue?vue&type=script&setup=true&lang.ts
var D = { class: "flex flex-col gap-4" }, O = {
	class: "flex flex-wrap items-center gap-2",
	"data-testid": "cortex-tags"
}, k = ["data-testid"], A = { class: "flex flex-wrap gap-1" }, j = /* @__PURE__ */ u({
	__name: "index",
	setup(u) {
		let { t: j } = w(), M = T(), N = E(), P = a(() => typeof M.query.tag == "string" && M.query.tag !== "" ? M.query.tag : null), F = p(""), { data: I, pending: L, failed: R, status: z, reload: B } = e(async (e) => ({
			tools: t(await e.GET("/tools", { params: { query: P.value === null ? {} : { tag: P.value } } })).data,
			tags: P.value === null ? null : t(await e.GET("/tools")).data.flatMap((e) => e.tags)
		}));
		_(P, () => void B());
		let V = a(() => [...new Set(I.value?.tags ?? (I.value?.tools ?? []).flatMap((e) => e.tags))].sort()), H = a(() => (I.value?.tools ?? []).filter((e) => F.value === "" || e.name.toLowerCase().includes(F.value.toLowerCase()))), U = a(() => [
			{
				accessorKey: "name",
				header: j("cortex.agent.name")
			},
			{
				accessorKey: "description",
				header: j("cortex.tools.description")
			},
			{
				id: "tags",
				header: j("cortex.tools.tags")
			},
			{
				id: "actions",
				header: j("cortex.actions"),
				meta: { class: {
					th: "text-right",
					td: "text-right"
				} }
			}
		]);
		function W(e) {
			N.push({ query: {
				...M.query,
				tag: e ?? void 0
			} });
		}
		return (e, t) => {
			let a = b, u = S, p = x, _ = y, w = C;
			return f(), o(r, {
				title: g(j)("cortex.tools.title"),
				"screen-key": "cortex.tools"
			}, {
				default: v(() => [l(n, {
					ready: !g(L),
					failed: g(R),
					status: g(z)
				}, {
					default: v(() => [c("div", D, [c("div", O, [
						l(a, {
							size: "xs",
							color: "neutral",
							variant: g(P) === null ? "solid" : "outline",
							label: g(j)("cortex.tools.all_tags"),
							"data-testid": "cortex-tag-all",
							onClick: t[0] ||= (e) => W(null)
						}, null, 8, ["variant", "label"]),
						(f(!0), s(i, null, m(g(V), (e) => (f(), o(a, {
							key: e,
							size: "xs",
							color: "neutral",
							variant: g(P) === e ? "solid" : "outline",
							label: e,
							"data-testid": `cortex-tag-${e}`,
							onClick: (t) => W(e)
						}, null, 8, [
							"variant",
							"label",
							"data-testid",
							"onClick"
						]))), 128)),
						l(u, {
							modelValue: g(F),
							"onUpdate:modelValue": t[1] ||= (e) => d(F) ? F.value = e : null,
							class: "ml-auto",
							icon: "i-lucide-search",
							placeholder: g(j)("cortex.tools.search"),
							"data-testid": "cortex-tool-search"
						}, null, 8, ["modelValue", "placeholder"])
					]), g(H).length === 0 ? (f(), o(p, {
						key: 0,
						icon: "i-lucide-wrench",
						title: g(j)("cortex.tools.empty"),
						variant: "naked",
						role: "status",
						"data-testid": "cortex-empty"
					}, null, 8, ["title"])) : (f(), o(w, {
						key: 1,
						data: g(H),
						columns: g(U),
						"data-testid": "cortex-tools"
					}, {
						"name-cell": v(({ row: e }) => [c("code", {
							class: "text-xs",
							"data-testid": `cortex-tool-${e.original.name}`
						}, h(e.original.name), 9, k)]),
						"tags-cell": v(({ row: e }) => [c("div", A, [(f(!0), s(i, null, m(e.original.tags, (e) => (f(), o(_, {
							key: e,
							color: "neutral",
							variant: "subtle",
							size: "sm",
							label: e
						}, null, 8, ["label"]))), 128))])]),
						"actions-cell": v(({ row: e }) => [l(a, {
							size: "xs",
							variant: "outline",
							icon: "i-lucide-file-text",
							to: `/cortex/tools/${e.original.name}/description`,
							label: g(j)("cortex.tools.edit_description"),
							"data-testid": `cortex-describe-${e.original.name}`
						}, null, 8, [
							"to",
							"label",
							"data-testid"
						])]),
						_: 1
					}, 8, ["data", "columns"]))])]),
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
export { j as default };
