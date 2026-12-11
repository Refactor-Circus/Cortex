import { g as e, l as t, o as n, p as r, r as i } from "./cortex-DiuHYYcF.js";
import { t as a } from "./CortexLoad-IWQzuE-R.js";
import { t as o } from "./CortexPage-CaKTMx-8.js";
import { computed as s, createBlock as c, createElementVNode as l, defineComponent as u, openBlock as d, toDisplayString as f, unref as p, withCtx as m } from "vue";
import { UAlert as h } from "@refactor-circus/atrium/ui";
import { useI18n as g } from "vue-i18n";
import { useRoute as _ } from "vue-router";
// src/pages/virtual-servers/history.vue?vue&type=script&setup=true&lang.ts
var v = {
	class: "text-sm text-muted",
	"data-testid": "cortex-server-history-hint"
}, y = /* @__PURE__ */ u({
	__name: "history",
	setup(u) {
		let { t: y } = g(), b = _(), x = s(() => String(b.params.slug)), S = s(() => n(b.query)), C = s(() => S.value.owner), { data: w, pending: T, failed: E, status: D } = r(async (e) => S.value.invalid ? null : i(await e.GET("/virtual-servers/{server}", { params: {
			path: { server: x.value },
			query: t(C.value)
		} })).data);
		return (t, n) => {
			let r = h;
			return d(), c(o, {
				title: p(w) ? p(y)("cortex.virtual_servers.history_title", { server: p(w).name }) : p(y)("cortex.virtual_servers.history"),
				"screen-key": "cortex.virtual-server-history",
				record: p(w)?.id ?? null,
				back: {
					to: p(e)(p(x), p(C)),
					label: p(w)?.name ?? p(y)("cortex.virtual_servers.title")
				}
			}, {
				default: m(() => [p(S).invalid ? (d(), c(r, {
					key: 0,
					color: "error",
					variant: "subtle",
					icon: "i-lucide-circle-alert",
					title: p(y)("cortex.state.invalid_owner"),
					"data-testid": "cortex-invalid-owner"
				}, null, 8, ["title"])) : (d(), c(a, {
					key: 1,
					ready: !p(T) && p(w) !== null,
					failed: p(E),
					status: p(D)
				}, {
					default: m(() => [l("p", v, f(p(y)("cortex.virtual_servers.history_hint")), 1)]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				]))]),
				_: 1
			}, 8, [
				"title",
				"record",
				"back"
			]);
		};
	}
});
export { y as default };
