import { c as e, f as t, h as n, l as r, m as i, n as a, o, p as s, r as c, s as l } from "./cortex-DiuHYYcF.js";
import { t as u } from "./CortexActionError-DmjbkhnA.js";
import { t as d } from "./CortexLoad-IWQzuE-R.js";
import { t as f } from "./CortexOwnerCell-CpCH2Jn7.js";
import { t as p } from "./CortexOwnerFilter-Byn2FZAa.js";
import { t as m } from "./CortexPage-CaKTMx-8.js";
import { computed as h, createBlock as g, createCommentVNode as _, createElementBlock as v, createElementVNode as y, createTextVNode as b, createVNode as x, defineComponent as S, openBlock as C, ref as w, toDisplayString as T, unref as E, watch as D, withCtx as O } from "vue";
import { UAlert as k, UButton as ee, UEmpty as te, ULink as ne, UTable as re } from "@refactor-circus/atrium/ui";
import { useI18n as ie } from "vue-i18n";
import { useRoute as ae, useRouter as A } from "vue-router";
// src/pages/virtual-agents/index.vue?vue&type=script&setup=true&lang.ts
var j = { class: "flex flex-col gap-4" }, M = { class: "flex flex-col gap-4" }, N = { class: "text-xs" }, P = { class: "flex justify-end gap-2" }, F = {
	key: 2,
	class: "flex items-center gap-2",
	"data-testid": "cortex-pages"
}, I = { class: "text-sm text-muted" }, L = /* @__PURE__ */ S({
	__name: "index",
	setup(S) {
		let { t: L } = ie(), R = ae(), z = A(), B = t(), V = h(() => Math.max(1, Number(R.query.page) || 1)), H = h(() => o(R.query)), U = h(() => H.value.owner ? {
			mode: "owner",
			owner: H.value.owner
		} : R.query.owners === "all" ? { mode: "all" } : { mode: "unowned" }), W = h(() => U.value.mode === "owner" ? r(U.value.owner) : U.value.mode === "all" ? { all_owners: "true" } : {}), G = w(!1), { client: K, data: q, pending: oe, failed: se, status: ce, reload: J } = s(async (e) => H.value.invalid ? null : c(await e.GET("/virtual-agents", { params: { query: {
			page: V.value,
			...W.value
		} } })));
		K && a(K).then((e) => {
			G.value = e;
		}), D(() => [
			V.value,
			JSON.stringify(W.value),
			H.value.invalid
		], () => void J());
		let Y = h(() => q.value?.data ?? []), X = h(() => q.value?.meta?.last_page ?? 1), Z = h(() => [
			{
				accessorKey: "name",
				header: L("cortex.agent.name")
			},
			{
				accessorKey: "slug",
				header: L("cortex.agent.slug")
			},
			{
				id: "owner",
				header: L("cortex.owner.owner")
			},
			{
				id: "prompt",
				header: L("cortex.agent.prompt")
			},
			{
				id: "provider",
				header: L("cortex.agent.provider")
			},
			{
				id: "model",
				header: L("cortex.agent.model")
			},
			{
				id: "actions",
				header: L("cortex.actions"),
				meta: { class: {
					th: "text-right",
					td: "text-right"
				} }
			}
		]);
		function Q(t) {
			let n = e(t);
			return n ? `${t.slug}@${l(n)}` : t.slug;
		}
		function $(e) {
			z.push({ query: {
				...R.query,
				page: e > 1 ? String(e) : void 0
			} });
		}
		function le(e) {
			z.push({ query: {
				owners: e.mode === "all" ? "all" : void 0,
				owner_type: e.mode === "owner" ? e.owner.owner_type : void 0,
				owner_id: e.mode === "owner" ? e.owner.owner_id : void 0
			} });
		}
		async function ue(t) {
			if (!K || !window.confirm(L("cortex.virtual_agents.confirm_delete"))) return;
			let n = r(e(t));
			await B.run(async () => c(await K.DELETE("/virtual-agents/{agent}", { params: {
				path: { agent: t.slug },
				query: n
			} }))) && await J();
		}
		return (t, r) => {
			let a = ee, o = k, s = te, c = ne, l = re;
			return C(), g(m, {
				title: E(L)("cortex.virtual_agents.title"),
				"screen-key": "cortex.virtual-agents"
			}, {
				actions: O(() => [x(a, {
					to: "/cortex/virtual-agents/create",
					icon: "i-lucide-plus",
					label: E(L)("cortex.virtual_agents.new"),
					"data-testid": "cortex-new-agent"
				}, null, 8, ["label"])]),
				default: O(() => [y("div", j, [x(p, {
					"model-value": E(U),
					"can-list-all": E(G),
					"onUpdate:modelValue": le
				}, null, 8, ["model-value", "can-list-all"]), E(H).invalid ? (C(), g(o, {
					key: 0,
					color: "error",
					variant: "subtle",
					icon: "i-lucide-circle-alert",
					title: E(L)("cortex.state.invalid_owner"),
					"data-testid": "cortex-invalid-owner"
				}, null, 8, ["title"])) : (C(), g(d, {
					key: 1,
					ready: !E(oe),
					failed: E(se),
					status: E(ce)
				}, {
					default: O(() => [y("div", M, [
						x(u, {
							forbidden: E(B).forbidden.value,
							message: E(B).message.value
						}, null, 8, ["forbidden", "message"]),
						E(Y).length === 0 ? (C(), g(s, {
							key: 0,
							icon: "i-lucide-bot",
							title: E(L)("cortex.virtual_agents.empty"),
							variant: "naked",
							role: "status",
							"data-testid": "cortex-empty"
						}, null, 8, ["title"])) : (C(), g(l, {
							key: 1,
							data: E(Y),
							columns: E(Z),
							"data-testid": "cortex-virtual-agents"
						}, {
							"name-cell": O(({ row: t }) => [x(c, {
								to: E(i)(t.original.slug, E(e)(t.original)),
								class: "font-medium hover:underline",
								"data-testid": `cortex-agent-${Q(t.original)}`
							}, {
								default: O(() => [b(T(t.original.name), 1)]),
								_: 2
							}, 1032, ["to", "data-testid"])]),
							"slug-cell": O(({ row: e }) => [y("code", N, T(e.original.slug), 1)]),
							"owner-cell": O(({ row: e }) => [x(f, { agent: e.original }, null, 8, ["agent"])]),
							"prompt-cell": O(({ row: e }) => [b(T(e.original.published_version ? `v${e.original.published_version}` : "—"), 1)]),
							"provider-cell": O(({ row: e }) => [b(T(e.original.provider ?? "—"), 1)]),
							"model-cell": O(({ row: e }) => [b(T(e.original.model ?? "—"), 1)]),
							"actions-cell": O(({ row: t }) => [y("div", P, [
								x(a, {
									size: "xs",
									variant: "outline",
									icon: "i-lucide-pencil",
									to: E(i)(t.original.slug, E(e)(t.original)),
									label: E(L)("cortex.edit"),
									"data-testid": `cortex-edit-${Q(t.original)}`
								}, null, 8, [
									"to",
									"label",
									"data-testid"
								]),
								x(a, {
									size: "xs",
									variant: "outline",
									icon: "i-lucide-play",
									to: E(n)(t.original.slug, E(e)(t.original)),
									label: E(L)("cortex.run.run"),
									"data-testid": `cortex-run-${Q(t.original)}`
								}, null, 8, [
									"to",
									"label",
									"data-testid"
								]),
								x(a, {
									size: "xs",
									color: "error",
									variant: "outline",
									icon: "i-lucide-trash",
									label: E(L)("cortex.delete"),
									"data-testid": `cortex-delete-${Q(t.original)}`,
									onClick: (e) => ue(t.original)
								}, null, 8, [
									"label",
									"data-testid",
									"onClick"
								])
							])]),
							_: 1
						}, 8, ["data", "columns"])),
						E(X) > 1 ? (C(), v("div", F, [
							x(a, {
								size: "xs",
								variant: "outline",
								icon: "i-lucide-chevron-left",
								disabled: E(V) <= 1,
								"aria-label": E(L)("cortex.previous"),
								"data-testid": "cortex-previous",
								onClick: r[0] ||= (e) => $(E(V) - 1)
							}, null, 8, ["disabled", "aria-label"]),
							y("span", I, T(E(L)("cortex.page", {
								page: E(V),
								last: E(X)
							})), 1),
							x(a, {
								size: "xs",
								variant: "outline",
								icon: "i-lucide-chevron-right",
								disabled: E(V) >= E(X),
								"aria-label": E(L)("cortex.next"),
								"data-testid": "cortex-next",
								onClick: r[1] ||= (e) => $(E(V) + 1)
							}, null, 8, ["disabled", "aria-label"])
						])) : _("", !0)
					])]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				]))])]),
				_: 1
			}, 8, ["title"]);
		};
	}
});
export { L as default };
