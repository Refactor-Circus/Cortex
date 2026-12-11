import { c as e, s as t } from "./cortex-DiuHYYcF.js";
import { computed as n, createCommentVNode as r, createElementBlock as i, defineComponent as a, openBlock as o, toDisplayString as s, unref as c } from "vue";
// src/components/CortexOwnerCell.vue?vue&type=script&setup=true&lang.ts
var l = {
	key: 0,
	class: "text-xs",
	"data-testid": "cortex-owner"
}, u = /* @__PURE__ */ a({
	__name: "CortexOwnerCell",
	props: { agent: {} },
	setup(a) {
		let u = a, d = n(() => t(e(u.agent)));
		return (e, t) => c(d) ? (o(), i("code", l, s(c(d)), 1)) : r("", !0);
	}
});
export { u as t };
