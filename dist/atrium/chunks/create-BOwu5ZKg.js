import { c as e, g as t } from "./cortex-DiuHYYcF.js";
import { t as n } from "./CortexPage-CaKTMx-8.js";
import { t as r } from "./CortexServerForm-DqlZhwB3.js";
import { createBlock as i, createVNode as a, defineComponent as o, openBlock as s, unref as c, withCtx as l } from "vue";
import { useI18n as u } from "vue-i18n";
import { useRouter as d } from "vue-router";
// src/pages/virtual-servers/create.vue
var f = /* @__PURE__ */ o({
	__name: "create",
	setup(o) {
		let { t: f } = u(), p = d();
		function m(n) {
			p.push(t(n.slug, e(n)));
		}
		return (e, t) => (s(), i(n, {
			title: c(f)("cortex.virtual_servers.new"),
			"screen-key": "cortex.virtual-server-create",
			back: {
				to: "/cortex/virtual-servers",
				label: c(f)("cortex.virtual_servers.title")
			}
		}, {
			default: l(() => [a(r, {
				server: null,
				onSaved: m
			})]),
			_: 1
		}, 8, ["title", "back"]));
	}
});
export { f as default };
