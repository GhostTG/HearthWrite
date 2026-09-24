(function () {
  "use strict";

  var hwAnalyticsMetricConfig = {
    readers: {
      label: "Unique Readers",
      title: "Unique Readers Over Time",
      subtitle: "The number of distinct readers who opened your story during this period.",
      summaryTitle: "Unique Readers",
      description: "Unique readers who opened your story in the selected period.",
      sourceLabel: "Strongest growth source",
      sourceText: "Based on tracked story opens",
      actionLabel: "View full reader growth",
      valueLabel: "unique readers",
    },
    views: {
      label: "Views",
      title: "Views Over Time",
      subtitle: "How often your story and chapters were opened during this period.",
      summaryTitle: "Views",
      description: "Total story and chapter opens recorded in the selected period.",
      sourceLabel: "Strongest traffic source",
      sourceText: "Based on tracked story and chapter opens",
      actionLabel: "View full traffic analytics",
      valueLabel: "views",
    },
    followers: {
      label: "Followers",
      title: "Followers Over Time",
      subtitle: "New follows recorded during this period.",
      summaryTitle: "Followers",
      description: "Readers who chose to follow your story in the selected period.",
      sourceLabel: "Follower growth driver",
      sourceText: "Based on follow interactions",
      actionLabel: "View follower analytics",
      valueLabel: "followers",
    },
    fan_score: {
      label: "Fan Score",
      title: "Fan Score Over Time",
      subtitle: "Composite audience-health score based on loyalty, strength, and engagement.",
      summaryTitle: "Fan Score",
      description: "Audience health based on fan loyalty, fan strength, and community engagement.",
      sourceLabel: "Score driver",
      sourceText: "Based on reader retention and engagement signals",
      actionLabel: "View fan intelligence",
      valueLabel: "fan score",
    },
  };

  function formatCompactValue(num) {
    var n = Number(num);
    if (!isFinite(n) || n < 0) return "N/A";
    if (n >= 1000000) return (n / 1000000).toFixed(1).replace(/\.0$/, "") + "M";
    if (n >= 1000) return (n / 1000).toFixed(1).replace(/\.0$/, "") + "K";
    return String(Math.round(n));
  }

  function chartYTicks(maxVal) {
    maxVal = Math.max(0, parseInt(maxVal, 10) || 0);
    if (maxVal <= 0) return [0, 1];
    if (maxVal <= 5) {
      var small = [];
      for (var s = 0; s <= maxVal; s++) small.push(s);
      return small;
    }
    var rawStep = maxVal / 5;
    var mag = Math.pow(10, Math.floor(Math.log10(Math.max(1, rawStep))));
    var norm = rawStep / mag;
    var nice = norm <= 1 ? 1 : norm <= 2 ? 2 : norm <= 5 ? 5 : 10;
    var step = Math.max(1, Math.floor(nice * mag));
    var niceMax = Math.ceil(maxVal / step) * step;
    var ticks = [];
    for (var t = 0; t <= niceMax; t += step) ticks.push(t);
    if (ticks[ticks.length - 1] < maxVal) ticks.push(maxVal);
    return ticks.filter(function (v, i, arr) {
      return arr.indexOf(v) === i;
    });
  }

  function initAnalyticsChart(root) {
    var wrap = root.querySelector("[data-hw-analytics-chart]");
    if (!wrap) return;

    var tooltip = wrap.querySelector("[data-hw-analytics-tooltip]");
    var seriesRaw = wrap.getAttribute("data-series");
    if (!tooltip || !seriesRaw) return;

    var series;
    try {
      series = JSON.parse(seriesRaw);
    } catch (err) {
      return;
    }

    var line = wrap.querySelector("[data-hw-analytics-line]");
    var area = wrap.querySelector(".hw-analytics-chart__area");
    var points = wrap.querySelectorAll("[data-hw-analytics-point]");
    var grid = wrap.querySelector(".hw-analytics-chart__grid");
    var yLabelsGroup = wrap.querySelector("[data-hw-analytics-y-labels]");
    var w = 720;
    var h = 200;
    var padLeft = 44;
    var padRight = 12;
    var padTop = 14;
    var padBottom = 34;
    var plotW = w - padLeft - padRight;
    var plotH = h - padTop - padBottom;

    function coordsForMetric(metric) {
      var values = series.map(function (row) {
        return Math.max(0, parseFloat(row[metric]) || 0);
      });
      var max = Math.max.apply(null, values.concat([0]));
      var ticks = chartYTicks(Math.ceil(max));
      var scaleMax = Math.max(1, ticks[ticks.length - 1] || 1);
      var step = plotW / Math.max(1, values.length - 1);
      var coords = values.map(function (val, i) {
        var x = padLeft + i * step;
        var y = padTop + plotH - (val / scaleMax) * plotH;
        return [x, y, val];
      });
      return { coords: coords, scaleMax: scaleMax, ticks: ticks };
    }

    function renderYAxis(scaleMax, ticks) {
      if (!grid || !yLabelsGroup) return;
      grid.innerHTML = "";
      var yOnly = yLabelsGroup.querySelectorAll(".hw-analytics-chart__y-label");
      yOnly.forEach(function (node) {
        node.remove();
      });
      ticks.forEach(function (tickVal) {
        var ratio = scaleMax > 0 ? tickVal / scaleMax : 0;
        var gy = padTop + plotH - ratio * plotH;
        var lineEl = document.createElementNS("http://www.w3.org/2000/svg", "line");
        lineEl.setAttribute("x1", String(padLeft));
        lineEl.setAttribute("y1", String(gy));
        lineEl.setAttribute("x2", String(padLeft + plotW));
        lineEl.setAttribute("y2", String(gy));
        lineEl.setAttribute("stroke", "rgba(36,33,29,0.1)");
        grid.appendChild(lineEl);

        var text = document.createElementNS("http://www.w3.org/2000/svg", "text");
        text.setAttribute("class", "hw-analytics-chart__y-label");
        text.setAttribute("x", String(padLeft - 6));
        text.setAttribute("y", String(gy));
        text.setAttribute("text-anchor", "end");
        text.setAttribute("dominant-baseline", "middle");
        text.setAttribute("fill", "rgba(92,86,78,0.92)");
        text.setAttribute("font-size", "10");
        text.setAttribute("font-family", "system-ui,sans-serif");
        text.setAttribute("font-weight", "600");
        text.textContent = String(tickVal);
        yLabelsGroup.insertBefore(text, yLabelsGroup.firstChild);
      });
    }

    function applyMetric(metric) {
      if (!hwAnalyticsMetricConfig[metric]) metric = "readers";
      var result = coordsForMetric(metric);
      var coords = result.coords;
      var poly = coords
        .map(function (c) {
          return c[0] + "," + c[1];
        })
        .join(" ");
      var areaPoints =
        padLeft + "," + (padTop + plotH) + " " + poly + " " + (padLeft + plotW) + "," + (padTop + plotH);

      if (line) line.setAttribute("points", poly);
      if (area) area.setAttribute("points", areaPoints);
      coords.forEach(function (c, i) {
        if (points[i]) {
          points[i].setAttribute("cx", String(c[0]));
          points[i].setAttribute("cy", String(c[1]));
        }
      });
      wrap.querySelectorAll("[data-hw-analytics-event]").forEach(function (node) {
        var eventIndex = parseInt(node.getAttribute("data-hw-analytics-event"), 10);
        if (isNaN(eventIndex) || !coords[eventIndex]) return;
        node.setAttribute("cx", String(coords[eventIndex][0]));
        node.setAttribute("cy", String(coords[eventIndex][1]));
      });
      renderYAxis(result.scaleMax, result.ticks);
      wrap.setAttribute("data-active-metric", metric);
      wrap.setAttribute("data-scale-max", String(result.scaleMax));
    }

    function hideTooltip() {
      tooltip.setAttribute("hidden", "");
      tooltip.classList.remove("is-visible");
      tooltip.innerHTML = "";
    }

    function showTooltip(index, clientX, clientY, metric) {
      var point = series[index];
      if (!point) {
        hideTooltip();
        return;
      }
      var rect = wrap.getBoundingClientRect();
      var x = clientX - rect.left;
      var y = clientY - rect.top;
      var val = point[metric];
      var lines = [
        "<strong>" + (point.date || "") + "</strong>",
        (hwAnalyticsMetricConfig[metric] ? hwAnalyticsMetricConfig[metric].summaryTitle : "Value") + ": " + (val != null ? val : "—"),
      ];
      if (point.event) lines.push("<em>" + point.event + "</em>");
      tooltip.innerHTML = lines.join("<br>");
      tooltip.style.left = x + "px";
      tooltip.style.top = y + "px";
      tooltip.removeAttribute("hidden");
      tooltip.classList.add("is-visible");
    }

    wrap.addEventListener("mousemove", function (e) {
      var target = e.target.closest("[data-hw-analytics-point]");
      if (!target) {
        hideTooltip();
        return;
      }
      var index = parseInt(target.getAttribute("data-hw-analytics-point"), 10);
      var metric = wrap.getAttribute("data-active-metric") || "readers";
      if (isNaN(index)) {
        hideTooltip();
        return;
      }
      showTooltip(index, e.clientX, e.clientY, metric);
    });

    wrap.addEventListener("mouseleave", hideTooltip);

    applyMetric(wrap.getAttribute("data-default-metric") || "readers");

    return { applyMetric: applyMetric };
  }

  function initAnalyticsMetricToggles(root, chartApi) {
    var group = root.querySelector("[data-hw-analytics-metric-toggles]");
    if (!group || !chartApi) return;

    var titleEl = root.querySelector("[data-hw-analytics-chart-title]");
    var subtitleEl = root.querySelector("[data-hw-analytics-chart-subtitle]");
    var summaryTitle = root.querySelector("[data-hw-analytics-summary-title]");
    var summaryDays = summaryTitle ? summaryTitle.textContent.match(/\((\d+)\s*Days\)/i) : null;
    var daysSuffix = summaryDays ? summaryDays[1] : "30";

    group.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-hw-analytics-metric]");
      if (!btn || btn.disabled) return;

      var metric = btn.getAttribute("data-hw-analytics-metric");
      if (!metric) return;

      group.querySelectorAll("[data-hw-analytics-metric]").forEach(function (el) {
        var active = el === btn;
        el.classList.toggle("is-active", active);
        el.setAttribute("aria-pressed", active ? "true" : "false");
      });

      chartApi.applyMetric(metric);

      var cfg = hwAnalyticsMetricConfig[metric];
      if (!cfg) return;

      var summaryValueEl = root.querySelector("[data-hw-analytics-summary-value]");
      var summaryDescEl = root.querySelector("[data-hw-analytics-summary-description]");
      var sourceLabelEl = root.querySelector("[data-hw-analytics-summary-source-label]");
      var sourceTextEl = root.querySelector("[data-hw-analytics-summary-source-text]");
      var actionLabelEl = root.querySelector("[data-hw-analytics-summary-action]");
      var chartWrap = root.querySelector("[data-hw-analytics-chart]");

      if (titleEl) titleEl.textContent = cfg.title;
      if (subtitleEl) subtitleEl.textContent = cfg.subtitle;
      if (summaryTitle) summaryTitle.textContent = cfg.summaryTitle + " (" + daysSuffix + " Days)";
      if (summaryDescEl) summaryDescEl.textContent = cfg.description;
      if (sourceLabelEl) sourceLabelEl.textContent = cfg.sourceLabel;
      if (sourceTextEl) sourceTextEl.textContent = cfg.sourceText;
      if (actionLabelEl) actionLabelEl.textContent = cfg.actionLabel;

      if (summaryValueEl && chartWrap) {
        var src = chartWrap.getAttribute("data-series");
        var data = [];
        try {
          data = src ? JSON.parse(src) : [];
        } catch (err) {
          data = [];
        }
        var metricValues = data
          .map(function (row) {
            var raw = row && row[metric] != null ? Number(row[metric]) : null;
            return isFinite(raw) ? raw : null;
          })
          .filter(function (v) {
            return v !== null;
          });

        if (!metricValues.length || metric === "fan_score") {
          summaryValueEl.textContent = metricValues.length && metric === "fan_score"
            ? formatCompactValue(metricValues[metricValues.length - 1])
            : "N/A";
        } else {
          var total = metricValues.reduce(function (sum, v) {
            return sum + v;
          }, 0);
          summaryValueEl.textContent = formatCompactValue(total);
        }
      }
    });

    group.addEventListener("keydown", function (e) {
      if (e.key !== "ArrowLeft" && e.key !== "ArrowRight") return;
      var buttons = Array.prototype.filter.call(
        group.querySelectorAll("[data-hw-analytics-metric]"),
        function (b) {
          return !b.disabled;
        }
      );
      var current = buttons.findIndex(function (b) {
        return b.classList.contains("is-active");
      });
      if (current < 0) return;
      var next = e.key === "ArrowRight" ? current + 1 : current - 1;
      if (next < 0) next = buttons.length - 1;
      if (next >= buttons.length) next = 0;
      buttons[next].focus();
      buttons[next].click();
      e.preventDefault();
    });
  }

  function initAnalyticsReviewsToggle(page) {
    var btn = page.querySelector("[data-hw-analytics-reviews-toggle]");
    var list = page.querySelector("[data-hw-analytics-reviews]");
    if (!btn || !list) return;
    btn.addEventListener("click", function () {
      var expanded = btn.getAttribute("aria-expanded") === "true";
      var next = !expanded;
      btn.setAttribute("aria-expanded", next ? "true" : "false");
      btn.textContent = next ? "Show fewer reviews" : "View all reviews";
      Array.prototype.forEach.call(list.querySelectorAll(".is-extra"), function (item) {
        if (next) {
          item.removeAttribute("hidden");
        } else {
          item.setAttribute("hidden", "");
        }
      });
    });
  }

  function initAnalyticsPage(root) {
    var page = root.querySelector("[data-hw-analytics-page]");
    if (!page) return;
    var chartApi = initAnalyticsChart(page);
    initAnalyticsMetricToggles(page, chartApi);
    initAnalyticsReviewsToggle(page);
  }

  document.addEventListener("DOMContentLoaded", function () {
    var root = document.querySelector("[data-hw-author-dashboard]");
    if (!root) return;
    initAnalyticsPage(root);
  });
})();
