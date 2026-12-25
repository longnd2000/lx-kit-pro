(function ($) {
	"use strict";

	var cfg = window.lxKitUiData || {};
	var faCatalog = null;
	var activeFaTarget = null;
	var faStyle = "all";

	function initSelect2($ctx) {
		var initMethod = typeof $.fn.selectWoo === "function" ? "selectWoo" : typeof $.fn.select2 === "function" ? "select2" : "";
		if (!initMethod) {
			return;
		}
		$ctx.find("select.lx-ui-select2").each(function () {
			var $el = $(this);
			if ($el.data("select2")) {
				return;
			}
			var placeholder = $el.attr("data-placeholder") || "";
			var allowClear = $el.attr("data-allow-clear") === "1" && !$el.prop("multiple");
			var $modal = $el.closest(".media-modal, .lx-ui-modal");
			var opts = {
				width: "100%",
				placeholder: placeholder,
				allowClear: allowClear,
				dropdownCssClass: "lx-ui-s2-dropdown",
			};
			if ($modal.length) {
				opts.dropdownParent = $modal;
			}
			$el[initMethod](opts);
		});

		$ctx.find("select.lx-ui-select2-ajax").each(function () {
			var $el = $(this);
			if ($el.data("select2")) {
				return;
			}
			var isMulti = $el.prop("multiple");
			var placeholder = $el.attr("data-placeholder") || (cfg.i18n && cfg.i18n.searchPosts) || "Gõ để tìm bài viết / sản phẩm...";
			var allowClear = $el.attr("data-allow-clear") === "1" && !isMulti;
			var $modal = $el.closest(".media-modal, .lx-ui-modal");
			var opts = {
				width: "100%",
				placeholder: placeholder,
				allowClear: allowClear,
				closeOnSelect: !isMulti,
				minimumInputLength: 0,
				dropdownCssClass: "lx-ui-s2-dropdown",
				language: {
					searching: function () {
						return (cfg.i18n && cfg.i18n.searching) || "Đang tìm...";
					},
					noResults: function () {
						return (cfg.i18n && cfg.i18n.noResults) || "Không tìm thấy kết quả phù hợp.";
					},
				},
				ajax: {
					url: cfg.ajaxUrl,
					type: "POST",
					dataType: "json",
					delay: 220,
					cache: true,
					data: function (params) {
						return {
							action: "lx_kit_search_posts",
							nonce: cfg.searchNonce,
							q: params.term || "",
							post_types: $el.attr("data-post-types") || "post",
						};
					},
					processResults: function (res) {
						var items = res && res.success && res.data && Array.isArray(res.data.items) ? res.data.items : [];
						return {
							results: items.map(function (item) {
								return {
									id: item.id,
									text: (item.title || "#" + item.id) + " (#" + item.id + ")",
								};
							}),
						};
					},
				},
			};
			if ($modal.length) {
				opts.dropdownParent = $modal;
			}
			$el[initMethod](opts);
		});
	}

	function initDatePickers($ctx) {
		if (typeof window.flatpickr !== "function") {
			return;
		}
		var hasVn = !!(window.flatpickr.l10ns && window.flatpickr.l10ns.vn);
		$ctx.find("input.lx-ui-flatpickr").each(function () {
			var el = this;
			if (el._flatpickr) {
				return;
			}
			var $el = $(el);
			var $wrap = $el.closest(".lx-ui-datetime-wrap");
			var $clear = $wrap.find(".lx-ui-datetime-clear");
			var isDt = $el.attr("data-fp-mode") === "datetime";

			window.flatpickr(el, {
				locale: hasVn ? "vn" : "default",
				enableTime: isDt,
				enableSeconds: isDt,
				time_24hr: true,
				dateFormat: isDt ? "Y-m-d H:i:S" : "Y-m-d",
				altInput: true,
				altFormat: isDt ? "d/m/Y H:i:S" : "d/m/Y",
				altInputClass: "lx-ui-input lx-ui-flatpickr-alt",
				allowInput: true,
				disableMobile: true,
				onValueUpdate: function (selectedDates, dateStr) {
					$clear.toggle(!!dateStr);
					$el.trigger("change");
				},
				onChange: function (selectedDates, dateStr) {
					$clear.toggle(!!dateStr);
				},
			});
		});
	}

	function initColorPickers($ctx) {
		if (typeof $.fn.wpColorPicker === "function") {
			$ctx.find("input.lx-ui-color-picker").each(function () {
				var $el = $(this);
				if (!$el.hasClass("wp-color-picker")) {
					$el.wpColorPicker({
						change: function () {
							$el.trigger("change");
						},
					});
				}
			});
		}
	}

	function initSortables($ctx) {
		$ctx.find(".lx-ui-repeater-rows").sortable({
			handle: ".lx-ui-repeater-handle",
			axis: "y",
			update: function (e, ui) {
				$(this)
					.children(".lx-ui-repeater-row")
					.each(function (idx) {
						$(this)
							.find(".lx-ui-repeater-num")
							.first()
							.text("#" + (idx + 1));
					});
			},
		});
	}

	function getFieldValue($field) {
		var type = $field.data("field-type");
		if (type === "true_false") {
			return $field.find(".lx-ui-switch-input").is(":checked") ? "1" : "0";
		}
		if (type === "checkbox") {
			var vals = [];
			$field.find('input[type="checkbox"]:checked').each(function () {
				vals.push($(this).val());
			});
			return vals;
		}
		var $sel = $field.find("> .lx-ui-field-input select").first();
		if ($sel.length) {
			return $sel.val();
		}
		var $inp = $field.find("> .lx-ui-field-input input, > .lx-ui-field-input textarea").first();
		return $inp.length ? $inp.val() : "";
	}

	function evaluateConditions() {
		$(".lx-ui-field[data-lx-cond]").each(function () {
			var $target = $(this);
			var rawCond = $target.attr("data-lx-cond");
			if (!rawCond) return;

			var groups;
			try {
				groups = JSON.parse(rawCond);
			} catch (e) {
				return;
			}
			if (!Array.isArray(groups) || !groups.length) return;

			var $scope = $target.closest(".lx-ui-repeater-row-body, .lx-ui-group-box, .lx-ui-fields-list, .lx-ui-card-body, .lx-ui-metabox-wrap, form");
			var anyGroupPassed = false;

			for (var g = 0; g < groups.length; g++) {
				var rules = groups[g];
				if (!Array.isArray(rules) || !rules.length) continue;
				var allRulesPassed = true;

				for (var r = 0; r < rules.length; r++) {
					var rule = rules[r];
					var depKey = rule.field || "";
					var op = rule.operator || "==";
					var expected = rule.value !== undefined ? String(rule.value) : "";

					var $dep = $scope.find('.lx-ui-field[data-field-key="' + depKey + '"]').first();
					if (!$dep.length) {
						$dep = $('.lx-ui-field[data-field-key="' + depKey + '"]').first();
					}
					if (!$dep.length) {
						continue;
					}

					var actual = getFieldValue($dep);
					var actualStr = Array.isArray(actual) ? actual[0] || "" : String(actual || "");
					var match = false;

					if (op === "==") {
						match = Array.isArray(actual) ? actual.indexOf(expected) !== -1 : actualStr === expected;
					} else if (op === "!=") {
						match = Array.isArray(actual) ? actual.indexOf(expected) === -1 : actualStr !== expected;
					} else if (op === "==empty") {
						match = actualStr === "" || actualStr === "0";
					} else if (op === "!=empty") {
						match = actualStr !== "" && actualStr !== "0";
					}

					if (!match) {
						allRulesPassed = false;
						break;
					}
				}

				if (allRulesPassed) {
					anyGroupPassed = true;
					break;
				}
			}

			$target.toggleClass("is-hidden-cond", !anyGroupPassed);
		});
	}

	// ── Tabs ────────────────────────────────────────────────────────────
	$(document).on("click", ".lx-ui-tab-btn", function () {
		var $btn = $(this);
		var idx = $btn.data("tab-index");
		var $wrap = $btn.closest(".lx-ui-tabs-wrap");
		$wrap.find(".lx-ui-tab-btn").removeClass("is-active");
		$btn.addClass("is-active");
		$wrap.find(".lx-ui-tab-panel").removeClass("is-active");
		$wrap.find('.lx-ui-tab-panel[data-tab-index="' + idx + '"]').addClass("is-active");
	});

	// ── Date / DateTime Picker (Flatpickr) ──────────────────────────────
	$(document).on("click", ".lx-ui-datetime-icon", function () {
		var el = $(this).closest(".lx-ui-datetime-field").find("input.lx-ui-flatpickr").get(0);
		if (el && el._flatpickr) {
			el._flatpickr.open();
		}
	});

	$(document).on("click", ".lx-ui-datetime-clear", function (e) {
		e.preventDefault();
		var $wrap = $(this).closest(".lx-ui-datetime-wrap");
		var el = $wrap.find("input.lx-ui-flatpickr").get(0);
		if (el && el._flatpickr) {
			el._flatpickr.clear();
		} else if (el) {
			el.value = "";
			$(el).trigger("change");
		}
		$(this).hide();
	});

	// ── Switch label sync & condition trigger ───────────────────────────
	$(document).on("change", ".lx-ui-switch-input", function () {
		var $cb = $(this);
		var $txt = $cb.closest(".lx-ui-switch").find(".lx-ui-switch-text");
		$txt.text($cb.is(":checked") ? $txt.data("on") : $txt.data("off"));
		evaluateConditions();
	});

	$(document).on("change input", ".lx-ui-field select, .lx-ui-field input, .lx-ui-field textarea", function () {
		evaluateConditions();
	});

	// ── Repeaters ───────────────────────────────────────────────────────
	$(document).on("click", ".lx-ui-repeater-add", function (e) {
		e.preventDefault();
		var $rep = $(this).closest(".lx-ui-repeater");
		var token = $rep.data("token");
		var $rows = $rep.find(".lx-ui-repeater-rows").first();
		var tplHtml = $rep.children("template.lx-ui-repeater-tpl").html() || "";
		var nextIdx = "r" + Date.now() + "_" + Math.floor(Math.random() * 1000);
		var rowHtml = tplHtml.split(token).join(nextIdx);
		var $newRow = $(rowHtml);
		$newRow.find(".lx-ui-repeater-num").first().text("#" + ($rows.children(".lx-ui-repeater-row").length + 1));
		$rows.append($newRow);
		initSelect2($newRow);
		initColorPickers($newRow);
		initDatePickers($newRow);
		initSortables($newRow);
		evaluateConditions();
	});

	$(document).on("click", ".lx-ui-repeater-remove", function (e) {
		e.preventDefault();
		var $row = $(this).closest(".lx-ui-repeater-row");
		var $rows = $row.parent();
		$row.remove();
		$rows.children(".lx-ui-repeater-row").each(function (idx) {
			$(this)
				.find(".lx-ui-repeater-num")
				.first()
				.text("#" + (idx + 1));
		});
	});

	$(document).on("click", ".lx-ui-repeater-toggle", function (e) {
		e.preventDefault();
		$(this).closest(".lx-ui-repeater-row").toggleClass("is-collapsed");
	});

	// ── Media: Image ────────────────────────────────────────────────────
	$(document).on("click", ".lx-ui-media-pick", function (e) {
		e.preventDefault();
		var $wrap = $(this).closest(".lx-ui-media-wrap");
		var frame = wp.media({ title: (cfg.i18n && cfg.i18n.chooseImage) || "Chọn hình ảnh", library: { type: "image" }, multiple: false });
		frame.on("select", function () {
			var att = frame.state().get("selection").first().toJSON();
			var thumb = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
			$wrap.find(".lx-ui-media-id").val(att.id);
			$wrap
				.find(".lx-ui-media-preview")
				.addClass("has-media")
				.html('<img src="' + thumb + '" alt="" />');
			$wrap.find(".lx-ui-media-clear").show();
		});
		frame.open();
	});

	$(document).on("click", ".lx-ui-media-clear", function (e) {
		e.preventDefault();
		var $wrap = $(this).closest(".lx-ui-media-wrap");
		$wrap.find(".lx-ui-media-id").val("0");
		$wrap.find(".lx-ui-media-preview").removeClass("has-media").empty();
		$(this).hide();
	});

	// ── Media: File ─────────────────────────────────────────────────────
	$(document).on("click", ".lx-ui-file-pick", function (e) {
		e.preventDefault();
		var $wrap = $(this).closest(".lx-ui-file-wrap");
		var frame = wp.media({ title: (cfg.i18n && cfg.i18n.chooseFile) || "Chọn tệp", multiple: false });
		frame.on("select", function () {
			var att = frame.state().get("selection").first().toJSON();
			$wrap.find(".lx-ui-file-id").val(att.id);
			$wrap.find(".lx-ui-file-name").text(att.filename || att.title || att.url);
			$wrap.find(".lx-ui-file-clear").show();
		});
		frame.open();
	});

	$(document).on("click", ".lx-ui-file-clear", function (e) {
		e.preventDefault();
		var $wrap = $(this).closest(".lx-ui-file-wrap");
		$wrap.find(".lx-ui-file-id").val("0");
		$wrap.find(".lx-ui-file-name").text("Chưa chọn tệp nào");
		$(this).hide();
	});

	// ── Media: Gallery ──────────────────────────────────────────────────
	function syncGalleryIds($wrap) {
		var ids = [];
		$wrap.find(".lx-ui-gallery-item").each(function () {
			ids.push($(this).data("id"));
		});
		$wrap.find(".lx-ui-gallery-ids").val(ids.join(","));
	}

	$(document).on("click", ".lx-ui-gallery-add", function (e) {
		e.preventDefault();
		var $wrap = $(this).closest(".lx-ui-gallery-wrap");
		var frame = wp.media({ title: (cfg.i18n && cfg.i18n.chooseGallery) || "Chọn thư viện ảnh", library: { type: "image" }, multiple: true });
		frame.on("select", function () {
			frame
				.state()
				.get("selection")
				.each(function (att) {
					var data = att.toJSON();
					if ($wrap.find('.lx-ui-gallery-item[data-id="' + data.id + '"]').length) return;
					var thumb = data.sizes && data.sizes.thumbnail ? data.sizes.thumbnail.url : data.url;
					$wrap.find(".lx-ui-gallery-grid").append('<div class="lx-ui-gallery-item" data-id="' + data.id + '"><img src="' + thumb + '" alt="" /><button type="button" class="lx-ui-gallery-remove">&times;</button></div>');
				});
			syncGalleryIds($wrap);
		});
		frame.open();
	});

	$(document).on("click", ".lx-ui-gallery-remove", function (e) {
		e.preventDefault();
		var $wrap = $(this).closest(".lx-ui-gallery-wrap");
		$(this).closest(".lx-ui-gallery-item").remove();
		syncGalleryIds($wrap);
	});

	// ── Post Object / Relationship Picker ───────────────────────────────
	var searchTimer = null;
	$(document).on("input focus", ".lx-ui-posts-search", function () {
		var $inp = $(this);
		var $picker = $inp.closest(".lx-ui-posts-picker");
		var $results = $picker.find(".lx-ui-posts-results");
		var q = $.trim($inp.val());

		clearTimeout(searchTimer);
		searchTimer = setTimeout(function () {
			$results.show().html('<div class="lx-ui-posts-result-item">' + ((cfg.i18n && cfg.i18n.searching) || "Đang tìm...") + "</div>");
			$.post(
				cfg.ajaxUrl,
				{
					action: "lx_kit_search_posts",
					nonce: cfg.searchNonce,
					q: q,
					post_types: $picker.data("post-types"),
				},
				function (res) {
					if (!res || !res.success || !res.data || !res.data.items.length) {
						$results.html('<div class="lx-ui-posts-result-item">' + ((cfg.i18n && cfg.i18n.noResults) || "Không tìm thấy.") + "</div>");
						return;
					}
					var html = "";
					$.each(res.data.items, function (_, item) {
						html += '<div class="lx-ui-posts-result-item" data-id="' + item.id + '" data-title="' + $("<div>").text(item.title).html() + '">' + "<span>" + $("<div>").text(item.title).html() + "</span><small>#" + item.id + "</small></div>";
					});
					$results.html(html);
				},
			);
		}, 220);
	});

	$(document).on("click", ".lx-ui-posts-result-item[data-id]", function () {
		var $item = $(this);
		var id = $item.data("id");
		var title = $item.data("title");
		var $picker = $item.closest(".lx-ui-posts-picker");
		var isMulti = $picker.data("multiple") === 1 || $picker.data("multiple") === "1";
		var inputName = $picker.data("input-name") + (isMulti ? "[]" : "");
		var $sel = $picker.find(".lx-ui-posts-selected");

		if (!isMulti) {
			$sel.empty();
		} else if ($sel.find('.lx-ui-post-chip[data-id="' + id + '"]').length) {
			$picker.find(".lx-ui-posts-results").hide();
			return;
		}

		$sel.append('<div class="lx-ui-post-chip" data-id="' + id + '">' + '<input type="hidden" name="' + inputName + '" value="' + id + '" />' + "<span>" + $("<div>").text(title).html() + " <small>(#" + id + ")</small></span>" + '<button type="button" class="lx-ui-post-chip-remove">&times;</button>' + "</div>");
		$picker.find(".lx-ui-posts-results").hide();
		$picker.find(".lx-ui-posts-search").val("");
	});

	$(document).on("click", ".lx-ui-post-chip-remove", function () {
		$(this).closest(".lx-ui-post-chip").remove();
	});

	$(document).on("click", function (e) {
		if (!$(e.target).closest(".lx-ui-posts-search-box").length) {
			$(".lx-ui-posts-results").hide();
		}
	});

	// ── Standalone FontAwesome Icon Picker ──────────────────────────────
	function loadFaCatalog(cb) {
		if (faCatalog !== null) {
			cb(faCatalog);
			return;
		}
		if (!cfg.faJsonUrl) {
			faCatalog = [];
			cb(faCatalog);
			return;
		}
		$.getJSON(cfg.faJsonUrl)
			.done(function (data) {
				faCatalog = Array.isArray(data) ? data : [];
				cb(faCatalog);
			})
			.fail(function () {
				faCatalog = [];
				cb(faCatalog);
			});
	}

	function renderFaGrid() {
		if (!faCatalog) return;
		var q = $.trim($("#lxKitFaSearchInput").val() || "").toLowerCase();
		var filtered = [];
		for (var i = 0; i < faCatalog.length; i++) {
			var it = faCatalog[i];
			if (faStyle !== "all" && it.s !== faStyle) continue;
			if (q && (it.c + " " + it.l + " " + (it.k || "")).toLowerCase().indexOf(q) === -1) continue;
			filtered.push(it);
			if (filtered.length >= 240) break;
		}
		$("#lxKitFaCountBadge").text(filtered.length + (filtered.length >= 240 ? "+" : ""));
		var $grid = $("#lxKitFaGrid");
		if (!filtered.length) {
			$grid.empty();
			$("#lxKitFaEmpty").show();
			return;
		}
		$("#lxKitFaEmpty").hide();
		var html = "";
		for (var j = 0; j < filtered.length; j++) {
			var icon = filtered[j];
			html += '<button type="button" class="lx-ui-fa-item" data-cls="' + icon.c + '">' + '<i class="' + icon.c + '"></i><span>' + icon.l + "</span></button>";
		}
		$grid.html(html);
	}

	$(document).on("click", ".lx-ui-fa-pick", function (e) {
		e.preventDefault();
		activeFaTarget = $(this).closest(".lx-ui-fa-wrap");
		$("#lxKitFaModal").addClass("is-open").attr("aria-hidden", "false");
		loadFaCatalog(function () {
			renderFaGrid();
			$("#lxKitFaSearchInput").focus();
		});
	});

	$(document).on("click", ".lx-ui-fa-clear", function (e) {
		e.preventDefault();
		var $wrap = $(this).closest(".lx-ui-fa-wrap");
		$wrap.find(".lx-ui-fa-input").val("").trigger("change");
		$wrap.find(".lx-ui-fa-preview").removeClass("has-icon").html("<span>—</span>");
		$(this).hide();
	});

	$(document).on("click", "#lxKitFaModal .lx-ui-fa-item", function () {
		if (!activeFaTarget) return;
		var cls = $(this).data("cls");
		activeFaTarget.find(".lx-ui-fa-input").val(cls).trigger("change");
		activeFaTarget
			.find(".lx-ui-fa-preview")
			.addClass("has-icon")
			.html('<i class="' + cls + '"></i>');
		activeFaTarget.find(".lx-ui-fa-clear").show();
		$("#lxKitFaModal").removeClass("is-open").attr("aria-hidden", "true");
	});

	$(document).on("input", "#lxKitFaSearchInput", renderFaGrid);
	$(document).on("click", "#lxKitFaModal .lx-ui-fa-tab", function () {
		$("#lxKitFaModal .lx-ui-fa-tab").removeClass("is-active");
		$(this).addClass("is-active");
		faStyle = $(this).data("style") || "all";
		renderFaGrid();
	});
	$(document).on("click", "#lxKitFaModal .lx-ui-modal-close, #lxKitFaModal .lx-ui-modal-backdrop", function () {
		$("#lxKitFaModal").removeClass("is-open").attr("aria-hidden", "true");
	});

	$(document).ready(function () {
		window.lxKitInitSelect2 = initSelect2;
		window.lxKitInitDatePickers = initDatePickers;
		var $doc = $(document);
		initSelect2($doc);
		initColorPickers($doc);
		initDatePickers($doc);
		initSortables($doc);
		evaluateConditions();
	});
})(jQuery);
