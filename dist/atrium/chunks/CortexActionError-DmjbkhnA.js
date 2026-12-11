import { AtriumNoAccess as e } from "@refactor-circus/atrium";
import { createBlock as t, createCommentVNode as n, defineComponent as r, openBlock as i, unref as a } from "vue";
import { UAlert as o } from "@refactor-circus/atrium/ui";
import { useI18n as s } from "vue-i18n";
// src/components/CortexActionError.vue
var c = /* @__PURE__ */ r({
	__name: "CortexActionError",
	props: {
		forbidden: { type: Boolean },
		message: {}
	},
	setup(r) {
		let { t: c } = s();
		return (s, l) => {
			let u = e, d = o;
			return r.forbidden ? (i(), t(u, {
				key: 0,
				compact: "",
				title: a(c)("cortex.state.action_forbidden")
			}, null, 8, ["title"])) : r.message ? (i(), t(d, {
				key: 1,
				color: "error",
				variant: "subtle",
				title: r.message,
				"data-testid": "cortex-action-error"
			}, null, 8, ["title"])) : n("", !0);
		};
	}
});
export { c as t };
