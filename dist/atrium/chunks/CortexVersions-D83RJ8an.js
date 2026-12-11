import { u as e } from "./cortex-BFMfjNV4.js";
import { t } from "./CortexActionError-DmjbkhnA.js";
import { atriumStatus as n } from "@refactor-circus/atrium";
import { Fragment as r, createBlock as i, createCommentVNode as a, createElementBlock as o, createElementVNode as s, createVNode as c, defineComponent as l, isRef as u, openBlock as d, ref as f, renderList as p, shallowRef as m, toDisplayString as h, unref as g, watch as _, withCtx as v } from "vue";
import { UBadge as y, UButton as b, UCard as x, UCheckbox as S, UForm as C, UFormField as w, UTextarea as T } from "@refactor-circus/atrium/ui";
import { useI18n as E } from "vue-i18n";
// src/components/CortexVersions.vue?vue&type=script&setup=true&lang.ts
var D = {
	class: "flex flex-col gap-5",
	"data-testid": "cortex-versions"
}, O = { class: "min-w-0" }, k = { class: "flex flex-wrap items-center gap-2" }, A = { class: "font-medium" }, ee = {
	key: 0,
	class: "mt-1 text-sm text-muted"
}, te = {
	class: "overflow-x-auto whitespace-pre-wrap rounded-md bg-elevated p-3 text-xs",
	"data-testid": "cortex-live"
}, j = { class: "font-medium" }, M = {
	key: 0,
	class: "text-sm text-muted"
}, N = {
	key: 1,
	class: "divide-y divide-default"
}, P = ["data-testid"], F = { class: "flex flex-wrap items-center gap-2" }, I = { class: "font-medium" }, L = {
	key: 1,
	class: "text-xs text-muted"
}, R = { class: "ml-auto flex items-center gap-2" }, z = {
	key: 0,
	class: "mt-2 overflow-x-auto whitespace-pre-wrap rounded-md bg-elevated p-3 text-xs"
}, B = { class: "font-medium" }, V = { key: 1 }, H = /* @__PURE__ */ l({
	__name: "CortexVersions",
	props: {
		api: {},
		live: {},
		liveTitle: {},
		published: {},
		override: { type: Boolean }
	},
	emits: ["changed"],
	setup(l, { emit: H }) {
		let U = l, W = H, { t: G } = E(), K = e(), q = m([]), J = f(!1), Y = f(null), X = f(U.live ?? ""), Z = f(!0);
		_(() => U.live, (e) => {
			X.value = e ?? "";
		});
		async function Q() {
			try {
				q.value = [...await U.api.list()].sort((e, t) => t.version - e.version), J.value = !1;
			} catch (e) {
				J.value = n(e) === 403, q.value = [];
			}
		}
		async function $(e) {
			e && (W("changed"), await Q());
		}
		async function ne() {
			await $(await K.run(() => U.api.store({
				content: X.value,
				publish: Z.value
			})));
		}
		async function re(e) {
			await $(await K.run(() => U.api.publish(e)));
		}
		async function ie() {
			let e = U.api.destroy;
			e && window.confirm(G("cortex.versions.confirm_remove")) && await $(await K.run(() => e()));
		}
		return Q(), (e, n) => {
			let f = y, m = x, _ = b, E = T, H = w, U = S, W = C;
			return d(), o("div", D, [
				c(t, {
					forbidden: g(K).forbidden.value,
					message: g(K).message.value
				}, null, 8, ["forbidden", "message"]),
				c(m, null, {
					header: v(() => [s("div", O, [s("div", k, [s("h3", A, h(l.liveTitle), 1), l.override ? (d(), o(r, { key: 0 }, [l.published === null ? (d(), i(f, {
						key: 1,
						color: "neutral",
						variant: "subtle",
						label: g(G)("cortex.versions.from_code"),
						"data-status": "from_code"
					}, null, 8, ["label"])) : (d(), i(f, {
						key: 0,
						color: "success",
						variant: "subtle",
						label: g(G)("cortex.versions.overridden", { version: l.published }),
						"data-status": "overridden"
					}, null, 8, ["label"]))], 64)) : a("", !0)]), l.override ? (d(), o("p", ee, h(l.published === null ? g(G)("cortex.versions.no_override_hint") : g(G)("cortex.versions.override_hint")), 1)) : a("", !0)])]),
					default: v(() => [s("pre", te, h(l.live ?? ""), 1)]),
					_: 1
				}),
				g(J) ? a("", !0) : (d(), i(m, {
					key: 0,
					"data-testid": "cortex-versions-card"
				}, {
					header: v(() => [s("h3", j, h(g(G)("cortex.versions.title")), 1)]),
					default: v(() => [g(q).length === 0 ? (d(), o("p", M, h(g(G)("cortex.versions.none")), 1)) : (d(), o("ul", N, [(d(!0), o(r, null, p(g(q), (e) => (d(), o("li", {
						key: e.version,
						class: "py-2",
						"data-testid": `cortex-version-${e.version}`
					}, [s("div", F, [
						s("span", I, "v" + h(e.version), 1),
						e.version === l.published ? (d(), i(f, {
							key: 0,
							color: "success",
							variant: "subtle",
							label: g(G)("cortex.versions.published"),
							"data-status": "published"
						}, null, 8, ["label"])) : a("", !0),
						e.created_at ? (d(), o("span", L, h(e.created_at), 1)) : a("", !0),
						s("div", R, [c(_, {
							size: "xs",
							color: "neutral",
							variant: "ghost",
							icon: g(Y) === e.version ? "i-lucide-eye-off" : "i-lucide-eye",
							label: g(Y) === e.version ? g(G)("cortex.versions.hide") : g(G)("cortex.versions.view"),
							"data-testid": `cortex-view-${e.version}`,
							onClick: () => {
								Y.value = g(Y) === e.version ? null : e.version;
							}
						}, null, 8, [
							"icon",
							"label",
							"data-testid",
							"onClick"
						]), e.version === l.published ? a("", !0) : (d(), i(_, {
							key: 0,
							size: "xs",
							variant: "outline",
							icon: "i-lucide-badge-check",
							label: g(G)("cortex.versions.publish"),
							loading: g(K).busy.value,
							"data-testid": `cortex-publish-${e.version}`,
							onClick: (t) => re(e.version)
						}, null, 8, [
							"label",
							"loading",
							"data-testid",
							"onClick"
						]))])
					]), g(Y) === e.version ? (d(), o("pre", z, h(e.content), 1)) : a("", !0)], 8, P))), 128))]))]),
					_: 1
				})),
				c(m, { "data-testid": "cortex-new-version" }, {
					header: v(() => [s("h3", B, h(g(G)("cortex.versions.new")), 1)]),
					default: v(() => [c(W, {
						class: "flex flex-col gap-4",
						onSubmit: ne
					}, {
						default: v(() => [
							c(H, {
								label: g(G)("cortex.versions.content"),
								error: g(K).error("content"),
								required: ""
							}, {
								default: v(() => [c(E, {
									modelValue: g(X),
									"onUpdate:modelValue": n[0] ||= (e) => u(X) ? X.value = e : null,
									rows: 8,
									class: "w-full font-mono",
									"data-testid": "cortex-version-content"
								}, null, 8, ["modelValue"])]),
								_: 1
							}, 8, ["label", "error"]),
							c(U, {
								modelValue: g(Z),
								"onUpdate:modelValue": n[1] ||= (e) => u(Z) ? Z.value = e : null,
								label: g(G)("cortex.versions.publish_now"),
								"data-testid": "cortex-version-publish"
							}, null, 8, ["modelValue", "label"]),
							s("div", null, [c(_, {
								type: "submit",
								icon: "i-lucide-file-plus",
								label: g(G)("cortex.versions.add"),
								loading: g(K).busy.value,
								"data-testid": "cortex-add-version"
							}, null, 8, ["label", "loading"])])
						]),
						_: 1
					})]),
					_: 1
				}),
				l.override && l.api.destroy && l.published !== null ? (d(), o("div", V, [c(_, {
					color: "error",
					variant: "outline",
					icon: "i-lucide-trash",
					label: g(G)("cortex.versions.remove"),
					"data-testid": "cortex-remove-override",
					onClick: ie
				}, null, 8, ["label"])])) : a("", !0)
			]);
		};
	}
});
export { H as t };
