import { AtriumIntegrationScreen as e, useHead as t } from "@refactor-circus/atrium";
import { createBlock as n, createCommentVNode as r, createElementBlock as i, createSlots as a, createVNode as o, defineComponent as s, openBlock as c, renderSlot as l, toDisplayString as u, withCtx as d } from "vue";
import { UButton as f, UDashboardNavbar as p, UDashboardPanel as m } from "@refactor-circus/atrium/ui";
// src/components/CortexPage.vue?vue&type=script&setup=true&lang.ts
var h = {
	key: 0,
	class: "mb-4 text-sm text-muted"
}, g = /* @__PURE__ */ s({
	__name: "CortexPage",
	props: {
		title: {},
		screenKey: {},
		record: {},
		description: {},
		back: {}
	},
	setup(s) {
		let g = s;
		return t({ title: () => g.title }), (t, g) => {
			let _ = f, v = p, y = e, b = m;
			return c(), n(b, null, {
				header: d(() => [o(v, { title: s.title }, a({
					right: d(() => [l(t.$slots, "actions")]),
					_: 2
				}, [s.back ? {
					name: "leading",
					fn: d(() => [o(_, {
						to: s.back.to,
						icon: "i-lucide-arrow-left",
						color: "neutral",
						variant: "ghost",
						"aria-label": s.back.label,
						"data-testid": "cortex-back"
					}, null, 8, ["to", "aria-label"])]),
					key: "0"
				} : void 0]), 1032, ["title"])]),
				body: d(() => [s.description ? (c(), i("p", h, u(s.description), 1)) : r("", !0), o(y, {
					"screen-key": s.screenKey,
					record: s.record ?? null
				}, {
					default: d(() => [l(t.$slots, "default")]),
					_: 3
				}, 8, ["screen-key", "record"])]),
				_: 3
			});
		};
	}
});
export { g as t };
