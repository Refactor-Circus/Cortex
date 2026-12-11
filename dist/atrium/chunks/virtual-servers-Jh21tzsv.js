import { a as e, c as t, g as n, l as r, n as i, o as a, p as o, r as s, s as c } from "./cortex-DiuHYYcF.js";
import { t as l } from "./CortexLoad-IWQzuE-R.js";
import { t as u } from "./CortexOwnerCell-CpCH2Jn7.js";
import { t as d } from "./CortexOwnerFilter-Byn2FZAa.js";
import { t as f } from "./CortexPage-CaKTMx-8.js";
import { computed as p, createBlock as m, createCommentVNode as h, createElementBlock as g, createElementVNode as _, createTextVNode as v, createVNode as y, defineComponent as b, openBlock as x, ref as S, toDisplayString as C, unref as w, watch as T, withCtx as E } from "vue";
import { UAlert as D, UBadge as O, UButton as ee, UEmpty as te, ULink as ne, UTable as re } from "@refactor-circus/atrium/ui";
import { useI18n as ie } from "vue-i18n";
import { useRoute as k, useRouter as A } from "vue-router";
// src/pages/virtual-servers/index.vue?vue&type=script&setup=true&lang.ts
var j = { class: "flex flex-col gap-4" }, M = { class: "flex flex-col gap-4" }, N = { class: "text-xs" }, P = { class: "flex flex-wrap items-center gap-2" }, F = { class: "text-sm" }, I = { class: "flex justify-end gap-2" }, L = {
	key: 2,
	class: "flex items-center gap-2",
	"data-testid": "cortex-pages"
}, R = { class: "text-sm text-muted" }, z = /* @__PURE__ */ b({
	__name: "index",
	setup(b) {
		let { t: z } = ie(), B = k(), V = A(), H = p(() => Math.max(1, Number(B.query.page) || 1)), U = p(() => a(B.query)), W = p(() => U.value.owner ? {
			mode: "owner",
			owner: U.value.owner
		} : B.query.owners === "all" ? { mode: "all" } : { mode: "unowned" }), G = p(() => W.value.mode === "owner" ? r(W.value.owner) : W.value.mode === "all" ? { all_owners: "true" } : {}), K = S(!1), { client: q, data: J, pending: ae, failed: oe, status: se, reload: ce } = o(async (e) => U.value.invalid ? null : s(await e.GET("/virtual-servers", { params: { query: {
			page: H.value,
			...G.value
		} } })));
		q && i(q).then((e) => {
			K.value = e;
		}), T(() => [
			H.value,
			JSON.stringify(G.value),
			U.value.invalid
		], () => void ce());
		let Y = p(() => J.value?.data ?? []), X = p(() => J.value?.meta?.last_page ?? 1), Z = p(() => [
			{
				accessorKey: "name",
				header: z("cortex.virtual_servers.name")
			},
			{
				accessorKey: "slug",
				header: z("cortex.virtual_servers.slug")
			},
			{
				id: "owner",
				header: z("cortex.owner.owner")
			},
			{
				id: "instructions",
				header: z("cortex.virtual_servers.instructions")
			},
			{
				id: "entries",
				header: z("cortex.virtual_servers.entries")
			},
			{
				id: "actions",
				header: z("cortex.actions"),
				meta: { class: {
					th: "text-right",
					td: "text-right"
				} }
			}
		]);
		function Q(e) {
			let n = t(e);
			return n ? `${e.slug}@${c(n)}` : e.slug;
		}
		function $(e) {
			V.push({ query: {
				...B.query,
				page: e > 1 ? String(e) : void 0
			} });
		}
		function le(e) {
			V.push({ query: {
				owners: e.mode === "all" ? "all" : void 0,
				owner_type: e.mode === "owner" ? e.owner.owner_type : void 0,
				owner_id: e.mode === "owner" ? e.owner.owner_id : void 0
			} });
		}
		return (r, i) => {
			let a = ee, o = D, s = te, c = ne, p = O, b = re;
			return x(), m(f, {
				title: w(z)("cortex.virtual_servers.title"),
				description: w(z)("cortex.virtual_servers.description"),
				"screen-key": "cortex.virtual-servers"
			}, {
				actions: E(() => [y(a, {
					to: "/cortex/virtual-servers/create",
					icon: "i-lucide-plus",
					label: w(z)("cortex.virtual_servers.new"),
					"data-testid": "cortex-new-server"
				}, null, 8, ["label"])]),
				default: E(() => [_("div", j, [y(d, {
					"model-value": w(W),
					"can-list-all": w(K),
					"onUpdate:modelValue": le
				}, null, 8, ["model-value", "can-list-all"]), w(U).invalid ? (x(), m(o, {
					key: 0,
					color: "error",
					variant: "subtle",
					icon: "i-lucide-circle-alert",
					title: w(z)("cortex.state.invalid_owner"),
					"data-testid": "cortex-invalid-owner"
				}, null, 8, ["title"])) : (x(), m(l, {
					key: 1,
					ready: !w(ae),
					failed: w(oe),
					status: w(se)
				}, {
					default: E(() => [_("div", M, [w(Y).length === 0 ? (x(), m(s, {
						key: 0,
						icon: "i-lucide-server-cog",
						title: w(z)("cortex.virtual_servers.empty"),
						variant: "naked",
						role: "status",
						"data-testid": "cortex-empty"
					}, null, 8, ["title"])) : (x(), m(b, {
						key: 1,
						data: w(Y),
						columns: w(Z),
						"data-testid": "cortex-virtual-servers"
					}, {
						"name-cell": E(({ row: e }) => [y(c, {
							to: w(n)(e.original.slug, w(t)(e.original)),
							class: "font-medium hover:underline",
							"data-testid": `cortex-server-${Q(e.original)}`
						}, {
							default: E(() => [v(C(e.original.name), 1)]),
							_: 2
						}, 1032, ["to", "data-testid"])]),
						"slug-cell": E(({ row: e }) => [_("code", N, C(e.original.slug), 1)]),
						"owner-cell": E(({ row: e }) => [y(u, { agent: e.original }, null, 8, ["agent"])]),
						"instructions-cell": E(({ row: e }) => [v(C(e.original.published_version ? `v${e.original.published_version}` : "—"), 1)]),
						"entries-cell": E(({ row: t }) => [_("div", P, [_("span", F, C(w(z)("cortex.virtual_servers.entry_count", {
							tools: t.original.tools.length,
							agents: t.original.virtual_agents.length + t.original.concrete_agents.length
						})), 1), w(e)(t.original) > 0 ? (x(), m(p, {
							key: 0,
							color: "warning",
							variant: "subtle",
							icon: "i-lucide-triangle-alert",
							label: w(z)("cortex.virtual_servers.missing", { count: w(e)(t.original) }),
							"data-testid": "cortex-server-missing"
						}, null, 8, ["label"])) : h("", !0)])]),
						"actions-cell": E(({ row: e }) => [_("div", I, [y(a, {
							size: "xs",
							variant: "outline",
							icon: "i-lucide-pencil",
							to: w(n)(e.original.slug, w(t)(e.original)),
							label: w(z)("cortex.edit"),
							"data-testid": `cortex-edit-${Q(e.original)}`
						}, null, 8, [
							"to",
							"label",
							"data-testid"
						]), y(a, {
							size: "xs",
							color: "neutral",
							variant: "outline",
							icon: "i-lucide-history",
							to: w(n)(e.original.slug, w(t)(e.original), "/history"),
							label: w(z)("cortex.virtual_servers.history"),
							"data-testid": `cortex-history-${Q(e.original)}`
						}, null, 8, [
							"to",
							"label",
							"data-testid"
						])])]),
						_: 1
					}, 8, ["data", "columns"])), w(X) > 1 ? (x(), g("div", L, [
						y(a, {
							size: "xs",
							variant: "outline",
							icon: "i-lucide-chevron-left",
							disabled: w(H) <= 1,
							"aria-label": w(z)("cortex.previous"),
							"data-testid": "cortex-previous",
							onClick: i[0] ||= (e) => $(w(H) - 1)
						}, null, 8, ["disabled", "aria-label"]),
						_("span", R, C(w(z)("cortex.page", {
							page: w(H),
							last: w(X)
						})), 1),
						y(a, {
							size: "xs",
							variant: "outline",
							icon: "i-lucide-chevron-right",
							disabled: w(H) >= w(X),
							"aria-label": w(z)("cortex.next"),
							"data-testid": "cortex-next",
							onClick: i[1] ||= (e) => $(w(H) + 1)
						}, null, 8, ["disabled", "aria-label"])
					])) : h("", !0)])]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				]))])]),
				_: 1
			}, 8, ["title", "description"]);
		};
	}
});
export { z as default };
