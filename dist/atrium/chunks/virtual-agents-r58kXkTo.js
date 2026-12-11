import { a as e, d as t, f as n, i as r, n as i, o as a, p as o, s, t as c, u as l } from "./cortex-BFMfjNV4.js";
import { t as u } from "./CortexActionError-DmjbkhnA.js";
import { t as d } from "./CortexLoad-IWQzuE-R.js";
import { t as f } from "./CortexOwnerCell-Bhpekc32.js";
import { t as p } from "./CortexPage-CaKTMx-8.js";
import { Fragment as m, computed as h, createBlock as g, createCommentVNode as _, createElementBlock as v, createElementVNode as y, createTextVNode as b, createVNode as x, defineComponent as S, isRef as C, openBlock as w, ref as T, toDisplayString as E, unref as D, watch as O, withCtx as k } from "vue";
import { UAlert as A, UButton as j, UEmpty as M, UForm as N, UFormField as P, UInput as F, ULink as I, USelect as L, UTable as R } from "@refactor-circus/atrium/ui";
import { useI18n as z } from "vue-i18n";
import { useRoute as ee, useRouter as te } from "vue-router";
// src/components/CortexOwnerFilter.vue
var ne = /* @__PURE__ */ S({
	__name: "CortexOwnerFilter",
	props: {
		modelValue: {},
		canListAll: { type: Boolean }
	},
	emits: ["update:modelValue"],
	setup(e, { emit: t }) {
		let n = e, r = t, { t: i } = z(), a = T(n.modelValue.mode), o = T(n.modelValue.mode === "owner" ? n.modelValue.owner.owner_type : ""), s = T(n.modelValue.mode === "owner" ? n.modelValue.owner.owner_id : "");
		O(() => n.modelValue, (e) => {
			a.value = e.mode, e.mode === "owner" && (o.value = e.owner.owner_type, s.value = e.owner.owner_id);
		});
		let c = h(() => [
			{
				label: i("cortex.owner.unowned"),
				value: "unowned"
			},
			...n.canListAll || a.value === "all" ? [{
				label: i("cortex.owner.any"),
				value: "all"
			}] : [],
			{
				label: i("cortex.owner.specific"),
				value: "owner"
			}
		]), l = h(() => o.value.trim() !== "" && s.value.trim() !== "" && !o.value.includes(":"));
		function u(e) {
			a.value = e === "all" || e === "owner" ? e : "unowned", (a.value === "unowned" || a.value === "all") && r("update:modelValue", { mode: a.value });
		}
		function d() {
			l.value && r("update:modelValue", {
				mode: "owner",
				owner: {
					owner_type: o.value.trim(),
					owner_id: s.value.trim()
				}
			});
		}
		return (e, t) => {
			let n = L, r = P, f = F, p = j, h = N;
			return w(), g(h, {
				class: "flex flex-wrap items-end gap-2",
				"data-testid": "cortex-owner-filter",
				onSubmit: d
			}, {
				default: k(() => [x(r, { label: D(i)("cortex.owner.filter") }, {
					default: k(() => [x(n, {
						"model-value": D(a),
						items: D(c),
						class: "w-48",
						"data-testid": "cortex-owner-mode",
						"onUpdate:modelValue": u
					}, null, 8, ["model-value", "items"])]),
					_: 1
				}, 8, ["label"]), D(a) === "owner" ? (w(), v(m, { key: 0 }, [
					x(r, {
						label: D(i)("cortex.owner.type"),
						required: ""
					}, {
						default: k(() => [x(f, {
							modelValue: D(o),
							"onUpdate:modelValue": t[0] ||= (e) => C(o) ? o.value = e : null,
							"data-testid": "cortex-owner-type"
						}, null, 8, ["modelValue"])]),
						_: 1
					}, 8, ["label"]),
					x(r, {
						label: D(i)("cortex.owner.id"),
						required: ""
					}, {
						default: k(() => [x(f, {
							modelValue: D(s),
							"onUpdate:modelValue": t[1] ||= (e) => C(s) ? s.value = e : null,
							"data-testid": "cortex-owner-id"
						}, null, 8, ["modelValue"])]),
						_: 1
					}, 8, ["label"]),
					x(p, {
						type: "submit",
						icon: "i-lucide-filter",
						label: D(i)("cortex.owner.apply"),
						disabled: !D(l),
						"data-testid": "cortex-owner-apply"
					}, null, 8, ["label", "disabled"])
				], 64)) : _("", !0)]),
				_: 1
			});
		};
	}
}), re = { class: "flex flex-col gap-4" }, ie = { class: "flex flex-col gap-4" }, ae = { class: "text-xs" }, B = { class: "flex justify-end gap-2" }, V = {
	key: 2,
	class: "flex items-center gap-2",
	"data-testid": "cortex-pages"
}, H = { class: "text-sm text-muted" }, U = /* @__PURE__ */ S({
	__name: "index",
	setup(m) {
		let { t: S } = z(), C = ee(), N = te(), P = l(), F = h(() => Math.max(1, Number(C.query.page) || 1)), L = h(() => r(C.query)), U = h(() => L.value.owner ? {
			mode: "owner",
			owner: L.value.owner
		} : C.query.owners === "all" ? { mode: "all" } : { mode: "unowned" }), W = h(() => U.value.mode === "owner" ? s(U.value.owner) : U.value.mode === "all" ? { all_owners: "true" } : {}), G = T(!1), { client: K, data: q, pending: oe, failed: se, status: ce, reload: J } = t(async (e) => L.value.invalid ? null : i(await e.GET("/virtual-agents", { params: { query: {
			page: F.value,
			...W.value
		} } })));
		K && c(K).then((e) => {
			G.value = e;
		}), O(() => [
			F.value,
			JSON.stringify(W.value),
			L.value.invalid
		], () => void J());
		let Y = h(() => q.value?.data ?? []), X = h(() => q.value?.meta?.last_page ?? 1), Z = h(() => [
			{
				accessorKey: "name",
				header: S("cortex.agent.name")
			},
			{
				accessorKey: "slug",
				header: S("cortex.agent.slug")
			},
			{
				id: "owner",
				header: S("cortex.owner.owner")
			},
			{
				id: "prompt",
				header: S("cortex.agent.prompt")
			},
			{
				id: "provider",
				header: S("cortex.agent.provider")
			},
			{
				id: "model",
				header: S("cortex.agent.model")
			},
			{
				id: "actions",
				header: S("cortex.actions"),
				meta: { class: {
					th: "text-right",
					td: "text-right"
				} }
			}
		]);
		function Q(t) {
			let n = a(t);
			return n ? `${t.slug}@${e(n)}` : t.slug;
		}
		function $(e) {
			N.push({ query: {
				...C.query,
				page: e > 1 ? String(e) : void 0
			} });
		}
		function le(e) {
			N.push({ query: {
				owners: e.mode === "all" ? "all" : void 0,
				owner_type: e.mode === "owner" ? e.owner.owner_type : void 0,
				owner_id: e.mode === "owner" ? e.owner.owner_id : void 0
			} });
		}
		async function ue(e) {
			if (!K || !window.confirm(S("cortex.virtual_agents.confirm_delete"))) return;
			let t = s(a(e));
			await P.run(async () => i(await K.DELETE("/virtual-agents/{agent}", { params: {
				path: { agent: e.slug },
				query: t
			} }))) && await J();
		}
		return (e, t) => {
			let r = j, i = A, s = M, c = I, l = R;
			return w(), g(p, {
				title: D(S)("cortex.virtual_agents.title"),
				"screen-key": "cortex.virtual-agents"
			}, {
				actions: k(() => [x(r, {
					to: "/cortex/virtual-agents/create",
					icon: "i-lucide-plus",
					label: D(S)("cortex.virtual_agents.new"),
					"data-testid": "cortex-new-agent"
				}, null, 8, ["label"])]),
				default: k(() => [y("div", re, [x(ne, {
					"model-value": D(U),
					"can-list-all": D(G),
					"onUpdate:modelValue": le
				}, null, 8, ["model-value", "can-list-all"]), D(L).invalid ? (w(), g(i, {
					key: 0,
					color: "error",
					variant: "subtle",
					icon: "i-lucide-circle-alert",
					title: D(S)("cortex.state.invalid_owner"),
					"data-testid": "cortex-invalid-owner"
				}, null, 8, ["title"])) : (w(), g(d, {
					key: 1,
					ready: !D(oe),
					failed: D(se),
					status: D(ce)
				}, {
					default: k(() => [y("div", ie, [
						x(u, {
							forbidden: D(P).forbidden.value,
							message: D(P).message.value
						}, null, 8, ["forbidden", "message"]),
						D(Y).length === 0 ? (w(), g(s, {
							key: 0,
							icon: "i-lucide-bot",
							title: D(S)("cortex.virtual_agents.empty"),
							variant: "naked",
							role: "status",
							"data-testid": "cortex-empty"
						}, null, 8, ["title"])) : (w(), g(l, {
							key: 1,
							data: D(Y),
							columns: D(Z),
							"data-testid": "cortex-virtual-agents"
						}, {
							"name-cell": k(({ row: e }) => [x(c, {
								to: D(n)(e.original.slug, D(a)(e.original)),
								class: "font-medium hover:underline",
								"data-testid": `cortex-agent-${Q(e.original)}`
							}, {
								default: k(() => [b(E(e.original.name), 1)]),
								_: 2
							}, 1032, ["to", "data-testid"])]),
							"slug-cell": k(({ row: e }) => [y("code", ae, E(e.original.slug), 1)]),
							"owner-cell": k(({ row: e }) => [x(f, { agent: e.original }, null, 8, ["agent"])]),
							"prompt-cell": k(({ row: e }) => [b(E(e.original.published_version ? `v${e.original.published_version}` : "—"), 1)]),
							"provider-cell": k(({ row: e }) => [b(E(e.original.provider ?? "—"), 1)]),
							"model-cell": k(({ row: e }) => [b(E(e.original.model ?? "—"), 1)]),
							"actions-cell": k(({ row: e }) => [y("div", B, [
								x(r, {
									size: "xs",
									variant: "outline",
									icon: "i-lucide-pencil",
									to: D(n)(e.original.slug, D(a)(e.original)),
									label: D(S)("cortex.edit"),
									"data-testid": `cortex-edit-${Q(e.original)}`
								}, null, 8, [
									"to",
									"label",
									"data-testid"
								]),
								x(r, {
									size: "xs",
									variant: "outline",
									icon: "i-lucide-play",
									to: D(o)(e.original.slug, D(a)(e.original)),
									label: D(S)("cortex.run.run"),
									"data-testid": `cortex-run-${Q(e.original)}`
								}, null, 8, [
									"to",
									"label",
									"data-testid"
								]),
								x(r, {
									size: "xs",
									color: "error",
									variant: "outline",
									icon: "i-lucide-trash",
									label: D(S)("cortex.delete"),
									"data-testid": `cortex-delete-${Q(e.original)}`,
									onClick: (t) => ue(e.original)
								}, null, 8, [
									"label",
									"data-testid",
									"onClick"
								])
							])]),
							_: 1
						}, 8, ["data", "columns"])),
						D(X) > 1 ? (w(), v("div", V, [
							x(r, {
								size: "xs",
								variant: "outline",
								icon: "i-lucide-chevron-left",
								disabled: D(F) <= 1,
								"aria-label": D(S)("cortex.previous"),
								"data-testid": "cortex-previous",
								onClick: t[0] ||= (e) => $(D(F) - 1)
							}, null, 8, ["disabled", "aria-label"]),
							y("span", H, E(D(S)("cortex.page", {
								page: D(F),
								last: D(X)
							})), 1),
							x(r, {
								size: "xs",
								variant: "outline",
								icon: "i-lucide-chevron-right",
								disabled: D(F) >= D(X),
								"aria-label": D(S)("cortex.next"),
								"data-testid": "cortex-next",
								onClick: t[1] ||= (e) => $(D(F) + 1)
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
export { U as default };
