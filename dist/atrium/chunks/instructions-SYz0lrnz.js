import { f as e, p as t, r as n, u as r } from "./cortex-DiuHYYcF.js";
import { t as i } from "./CortexActionError-DmjbkhnA.js";
import { t as a } from "./CortexLoad-IWQzuE-R.js";
import { t as o } from "./CortexPage-CaKTMx-8.js";
import { t as s } from "./CortexToolPicker-BmXGkpkP.js";
import { t as c } from "./CortexVersions-BQhTYzT7.js";
import { computed as l, createBlock as u, createCommentVNode as d, createElementVNode as f, createVNode as p, defineComponent as m, isRef as h, openBlock as g, ref as _, toDisplayString as v, unref as y, watch as b, withCtx as x } from "vue";
import { UAlert as S, UBadge as C, UButton as w, UCard as T, UCheckbox as E } from "@refactor-circus/atrium/ui";
import { useI18n as D } from "vue-i18n";
import { useRoute as O } from "vue-router";
// src/pages/servers/[server]/instructions.vue?vue&type=script&setup=true&lang.ts
var k = { class: "flex flex-col gap-3" }, A = { class: "flex flex-wrap items-center gap-2" }, j = { class: "font-medium" }, M = { class: "flex flex-col gap-4" }, N = { class: "flex items-center gap-2" }, P = /* @__PURE__ */ m({
	__name: "instructions",
	setup(m) {
		let { t: P } = D(), F = O(), I = e(), L = l(() => String(F.params.server)), R = () => ({ params: { path: { server: L.value } } }), { client: z, data: B, pending: V, failed: H, status: U, reload: W } = t(async (e) => {
			let [t, r, i] = await Promise.all([
				e.GET("/servers/{server}/instructions", R()).then((e) => n(e).data),
				e.GET("/servers").then((e) => n(e).data),
				e.GET("/tools").then((e) => n(e).data).catch(() => [])
			]);
			return {
				instruction: t,
				server: r.find((e) => e.name === L.value) ?? null,
				registered: i
			};
		}), G = l(() => B.value?.server ?? null), K = l(() => B.value?.instruction.published_content ?? G.value?.instructions ?? null), q = _([]), J = _(!1), Y = _(!1);
		b(G, (e) => {
			q.value = [...e?.tools ?? []];
		}, { immediate: !0 });
		let X = l(() => {
			let e = G.value?.tools ?? [], t = B.value?.registered ?? [];
			return [...e.map((e) => ({
				name: e,
				label: e,
				tags: t.find((t) => t.name === e)?.tags ?? []
			})), ...t.filter((t) => !e.includes(t.name)).map((e) => ({
				name: e.name,
				label: e.name,
				tags: e.tags
			}))];
		}), Z = {
			list: async () => n(await z.GET("/servers/{server}/instructions/versions", R())).data,
			store: async (e) => n(await z.POST("/servers/{server}/instructions/versions", {
				...R(),
				body: e
			})),
			publish: async (e) => n(await z.POST("/servers/{server}/instructions/versions/{version}/publish", { params: { path: {
				server: L.value,
				version: e
			} } })),
			destroy: async () => n(await z.DELETE("/servers/{server}/instructions", R()))
		};
		async function Q() {
			Y.value = q.value.length === 0 && !J.value, z && !Y.value && await I.run(async () => n(await z.PUT("/servers/{server}/tools", {
				...R(),
				body: r({ tools: q.value })
			}))) && (J.value = !1, await W());
		}
		async function $() {
			z && window.confirm(P("cortex.tools.confirm_restore")) && await I.run(async () => n(await z.DELETE("/servers/{server}/tools", R()))) && await W();
		}
		return (e, t) => {
			let n = C, r = S, l = E, m = w, _ = T;
			return g(), u(o, {
				title: y(P)("cortex.servers.instructions_title", { server: y(L) }),
				"screen-key": "cortex.server-instructions",
				record: y(L),
				back: {
					to: "/cortex/servers",
					label: y(P)("cortex.servers.title")
				}
			}, {
				default: x(() => [p(a, {
					ready: !y(V) && y(B) !== null,
					failed: y(H),
					status: y(U)
				}, {
					default: x(() => [f("div", k, [p(c, {
						api: Z,
						live: y(K),
						"live-title": y(P)("cortex.servers.instructions"),
						published: y(B)?.instruction.published_version ?? null,
						override: "",
						onChanged: y(W)
					}, null, 8, [
						"live",
						"live-title",
						"published",
						"onChanged"
					]), y(G) ? (g(), u(_, {
						key: 0,
						"data-testid": "cortex-server-tools"
					}, {
						header: x(() => [f("div", A, [f("h3", j, v(y(P)("cortex.agent.tools")), 1), y(G).tools_overridden ? (g(), u(n, {
							key: 0,
							color: "success",
							variant: "subtle",
							label: y(P)("cortex.tools.overridden"),
							"data-status": "overridden"
						}, null, 8, ["label"])) : (g(), u(n, {
							key: 1,
							color: "neutral",
							variant: "subtle",
							label: y(P)("cortex.versions.from_code"),
							"data-status": "from_code"
						}, null, 8, ["label"]))])]),
						default: x(() => [f("div", M, [
							p(i, {
								forbidden: y(I).forbidden.value,
								message: y(I).message.value
							}, null, 8, ["forbidden", "message"]),
							y(I).error("tools") ? (g(), u(r, {
								key: 0,
								color: "error",
								variant: "subtle",
								title: y(I).error("tools"),
								"data-testid": "cortex-tools-error"
							}, null, 8, ["title"])) : d("", !0),
							y(Y) ? (g(), u(r, {
								key: 1,
								color: "warning",
								variant: "subtle",
								title: y(P)("cortex.servers.confirm_empty_needed"),
								"data-testid": "cortex-confirm-empty-needed"
							}, null, 8, ["title"])) : d("", !0),
							p(s, {
								modelValue: y(q),
								"onUpdate:modelValue": t[0] ||= (e) => h(q) ? q.value = e : null,
								tools: y(X),
								"id-prefix": "cortex-server-tool-"
							}, null, 8, ["modelValue", "tools"]),
							p(l, {
								modelValue: y(J),
								"onUpdate:modelValue": t[1] ||= (e) => h(J) ? J.value = e : null,
								color: "error",
								label: y(P)("cortex.servers.confirm_empty"),
								"data-testid": "cortex-confirm-empty"
							}, null, 8, ["modelValue", "label"]),
							f("div", N, [p(m, {
								icon: "i-lucide-check",
								label: y(P)("cortex.tools.save"),
								loading: y(I).busy.value,
								"data-testid": "cortex-save-tools",
								onClick: Q
							}, null, 8, ["label", "loading"]), y(G).tools_overridden ? (g(), u(m, {
								key: 0,
								color: "neutral",
								variant: "ghost",
								icon: "i-lucide-undo-2",
								label: y(P)("cortex.tools.restore"),
								"data-testid": "cortex-restore-tools",
								onClick: $
							}, null, 8, ["label"])) : d("", !0)])
						])]),
						_: 1
					})) : d("", !0)])]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				])]),
				_: 1
			}, 8, [
				"title",
				"record",
				"back"
			]);
		};
	}
});
export { P as default };
