(function () {
  "use strict";

  var AUDIENCE_COLORS = {
    text: "rgba(246, 230, 208, 0.82)",
    grid: "rgba(191, 109, 46, 0.18)",
    orange: "#f97316",
    orangeFill: "rgba(249, 115, 22, 0.24)",
    copper: "#b45309",
    copperFill: "rgba(154, 52, 18, 0.36)",
    seg: {
      casual: "#f97316",
      loyal: "#c67b2b",
      core_fan: "#d6a34f",
      super_fan: "#4ade80",
    },
    donut: ["#f97316", "#b45309", "#d6a34f", "#4ade80", "#fbbf24", "#8b7355", "#64748b"],
  };

  var charts = {};

  function whenChartReady(cb) {
    if (typeof window.Chart !== "undefined") {
      cb();
      return;
    }
    var tries = 0;
    var timer = window.setInterval(function () {
      tries += 1;
      if (typeof window.Chart !== "undefined") {
        window.clearInterval(timer);
        cb();
      } else if (tries > 80) {
        window.clearInterval(timer);
        console.warn("[Hearthwrite] Chart.js did not load for Audience tab.");
      }
    }, 50);
  }

  function getPayload() {
    return window.HWAudienceAnalytics || null;
  }

  function fmtNumber(v) {
    var n = Number(v || 0);
    if (!isFinite(n)) return "0";
    return n.toLocaleString();
  }

  function chartOptions(extra) {
    return Object.assign(
      {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { labels: { color: AUDIENCE_COLORS.text } },
        },
        scales: {
          x: {
            ticks: { color: AUDIENCE_COLORS.text },
            grid: { color: AUDIENCE_COLORS.grid },
          },
          y: {
            beginAtZero: true,
            ticks: { color: AUDIENCE_COLORS.text },
            grid: { color: AUDIENCE_COLORS.grid },
          },
        },
      },
      extra || {}
    );
  }

  function seriesLabels(series) {
    return (series || []).map(function (row) {
      return row.label || row.date || "";
    });
  }

  function seriesValues(series) {
    return (series || []).map(function (row) {
      return Number(row.value || 0);
    });
  }

  function hasSeriesSignal(series) {
    var values = seriesValues(series);
    return values.length > 0 && values.some(function (v) {
      return v > 0;
    });
  }

  function toggleEmpty(el, showEmpty) {
    if (!el) return;
    el.hidden = !showEmpty;
  }

  function destroyChart(key) {
    if (charts[key]) {
      charts[key].destroy();
      charts[key] = null;
    }
  }

  function renderGrowth(payload) {
    var canvas = document.getElementById("hwAudienceGrowthChart");
    var empty = document.getElementById("hwAudienceGrowthEmpty");
    if (!canvas) return;

    var metricSelect = document.getElementById("hwAudienceGrowthMetric");
    var metricKey = metricSelect ? metricSelect.value : payload.defaultGrowthMetric || "total_readers";
    var series =
      (payload.growthSeriesByMetric && payload.growthSeriesByMetric[metricKey]) ||
      payload.growthSeries ||
      [];
    var labels = seriesLabels(series);
    var values = seriesValues(series);
    var hasData = hasSeriesSignal(series);

    toggleEmpty(empty, !hasData);
    canvas.hidden = !hasData;
    if (!hasData) {
      destroyChart("growth");
      return;
    }

    destroyChart("growth");
    charts.growth = new window.Chart(canvas, {
      type: "line",
      data: {
        labels: labels,
        datasets: [
          {
            label: metricKey.replace(/_/g, " "),
            data: values,
            borderColor: AUDIENCE_COLORS.orange,
            backgroundColor: AUDIENCE_COLORS.orangeFill,
            fill: true,
            tension: 0.35,
            pointRadius: 3,
            pointBackgroundColor: AUDIENCE_COLORS.orange,
            pointBorderColor: "#fff2df",
            borderWidth: 2,
          },
        ],
      },
      options: chartOptions({
        plugins: { legend: { display: false } },
      }),
    });
  }

  function renderNewReturning(payload) {
    var canvas = document.getElementById("hwNewReturningChart");
    var svgHost = document.getElementById("hwNewReturningStackedArea");
    var empty = document.getElementById("hwNewReturningEmpty");
    if (!canvas || !svgHost) return;

    var series = payload.newReturningSeries || [];
    var labels = seriesLabels(series);
    var normalizedSeries = series.map(function (r) {
      var newCount = Number(r.new_readers || 0);
      var returningCount = Number(r.returning_readers || 0);
      var total = newCount + returningCount;
      if (total <= 0) {
        return { newShare: 0, returningShare: 0, newCount: 0, returningCount: 0, total: 0 };
      }
      var newShare = (newCount / total) * 100;
      var returningShare = 100 - newShare;
      return {
        newShare: Number(newShare.toFixed(2)),
        returningShare: Number(returningShare.toFixed(2)),
        newCount: newCount,
        returningCount: returningCount,
        total: total
      };
    });
    var newVals = normalizedSeries.map(function (row) { return Number(row.newShare || 0); });
    var retVals = normalizedSeries.map(function (row) { return Number(row.returningShare || 0); });
    var hasData =
      payload.flags && payload.flags.nvr_has_data
        ? true
        : series.length > 0 &&
          newVals.concat(retVals).some(function (v) {
            return v > 0;
          });
    var avgNew = document.querySelector("[data-hw-audience-avg-new]");
    var avgRet = document.querySelector("[data-hw-audience-avg-returning]");
    if (avgNew) avgNew.textContent = Number(payload.avgNewShare || 0).toFixed(1) + "%";
    if (avgRet) avgRet.textContent = Number(payload.avgReturningShare || 0).toFixed(1) + "%";

    toggleEmpty(empty, !hasData);
    canvas.hidden = true;
    svgHost.hidden = !hasData;
    if (!hasData) {
      destroyChart("nvr");
      svgHost.innerHTML = "";
      return;
    }

    destroyChart("nvr");
    renderNewReturningStackedAreaChart(svgHost, labels, normalizedSeries, newVals, retVals);
  }

  function renderNewReturningStackedAreaChart(container, labels, normalizedSeries, newVals, retVals) {
    if (!container) return;
    var width = Math.max(680, container.clientWidth || 680);
    var height = 244;
    var pad = { top: 14, right: 14, bottom: 30, left: 42 };
    var chartW = Math.max(1, width - pad.left - pad.right);
    var chartH = Math.max(1, height - pad.top - pad.bottom);
    var count = Math.max(1, labels.length);
    var step = count > 1 ? chartW / (count - 1) : 0;

    function xAt(i) { return pad.left + (step * i); }
    function yAt(v) { return pad.top + ((100 - Math.max(0, Math.min(100, Number(v || 0)))) / 100) * chartH; }
    function areaPath(values, lowerValues) {
      if (!values.length) return "";
      var topPath = values.map(function (v, i) { return (i === 0 ? "M" : "L") + xAt(i) + " " + yAt(v); }).join(" ");
      var baseline = (lowerValues || []).slice().reverse().map(function (v, idx) {
        var i = values.length - 1 - idx;
        return "L" + xAt(i) + " " + yAt(v);
      }).join(" ");
      if (!baseline) {
        baseline = "L" + xAt(values.length - 1) + " " + yAt(0) + " L" + xAt(0) + " " + yAt(0);
      }
      return topPath + " " + baseline + " Z";
    }

    var yTicks = [0, 25, 50, 75, 100];
    var tickLabels = yTicks.map(function (v) {
      return "<text class='hw-audience-nvr-label' x='" + (pad.left - 8) + "' y='" + (yAt(v) + 4) + "' text-anchor='end'>" + v + "%</text>";
    }).join("");
    var gridLines = yTicks.map(function (v) {
      return "<line class='hw-audience-nvr-grid' x1='" + pad.left + "' y1='" + yAt(v) + "' x2='" + (pad.left + chartW) + "' y2='" + yAt(v) + "'></line>";
    }).join("");
    var xLabels = labels.map(function (label, i) {
      if (labels.length > 8 && (i % Math.ceil(labels.length / 8)) !== 0 && i !== labels.length - 1) return "";
      return "<text class='hw-audience-nvr-label' x='" + xAt(i) + "' y='" + (pad.top + chartH + 16) + "' text-anchor='middle'>" + String(label || "") + "</text>";
    }).join("");

    var newPath = areaPath(newVals, newVals.map(function () { return 0; }));
    var totalPath = areaPath(newVals.map(function (v, i) { return Number(v || 0) + Number(retVals[i] || 0); }), newVals);
    var hitRects = labels.map(function (_label, i) {
      var left = i === 0 ? xAt(i) - (step / 2 || 8) : xAt(i - 1) + (step / 2);
      var right = i === labels.length - 1 ? xAt(i) + (step / 2 || 8) : xAt(i) + (step / 2);
      return "<rect class='hw-audience-nvr-hit' data-nvr-idx='" + i + "' x='" + left + "' y='" + pad.top + "' width='" + Math.max(6, right - left) + "' height='" + chartH + "' fill='transparent'></rect>";
    }).join("");

    container.innerHTML =
      "<svg class='hw-audience-nvr-svg' viewBox='0 0 " + width + " " + height + "' preserveAspectRatio='none'>" +
        gridLines +
        "<path d='" + totalPath + "' fill='rgba(180, 83, 9, 0.36)'></path>" +
        "<path d='" + newPath + "' fill='rgba(249, 115, 22, 0.32)'></path>" +
        "<line class='hw-audience-nvr-axis' x1='" + pad.left + "' y1='" + (pad.top + chartH) + "' x2='" + (pad.left + chartW) + "' y2='" + (pad.top + chartH) + "'></line>" +
        "<line class='hw-audience-nvr-axis' x1='" + pad.left + "' y1='" + pad.top + "' x2='" + pad.left + "' y2='" + (pad.top + chartH) + "'></line>" +
        tickLabels +
        xLabels +
        hitRects +
      "</svg>" +
      "<div class='hw-audience-nvr-tooltip' id='hwAudienceNvrTooltip' hidden></div>";

    var tooltip = container.querySelector("#hwAudienceNvrTooltip");
    Array.prototype.slice.call(container.querySelectorAll(".hw-audience-nvr-hit")).forEach(function (hit) {
      hit.addEventListener("mouseenter", function () {
        var idx = Number(hit.getAttribute("data-nvr-idx") || 0);
        var row = normalizedSeries[idx] || {};
        if (!tooltip) return;
        if (Number(row.total || 0) <= 0) {
          tooltip.innerHTML = "<strong>" + String(labels[idx] || "") + "</strong><br/>No reader activity";
        } else {
          tooltip.innerHTML =
            "<strong>" + String(labels[idx] || "") + "</strong><br/>" +
            "New: " + fmtNumber(row.newCount || 0) + " (" + Number(row.newShare || 0).toFixed(1) + "%)<br/>" +
            "Returning: " + fmtNumber(row.returningCount || 0) + " (" + Number(row.returningShare || 0).toFixed(1) + "%)";
        }
        tooltip.hidden = false;
      });
      hit.addEventListener("mousemove", function (evt) {
        if (!tooltip) return;
        var rect = container.getBoundingClientRect();
        tooltip.style.left = (evt.clientX - rect.left) + "px";
        tooltip.style.top = (evt.clientY - rect.top) + "px";
      });
      hit.addEventListener("mouseleave", function () {
        if (!tooltip) return;
        tooltip.hidden = true;
      });
    });
  }

  function renderComposition(payload) {
    var canvas = document.getElementById("hwReaderCompositionChart");
    var empty = document.getElementById("hwReaderCompositionEmpty");
    var wrap = document.getElementById("hwReaderCompositionWrap");
    if (!canvas) return;

    var segments = payload.readerComposition || [];
    var total = segments.reduce(function (sum, row) {
      return sum + Number(row.count || 0);
    }, 0);
    var hasData =
      (payload.flags && payload.flags.composition_has_data) || total > 0;

    toggleEmpty(empty, !hasData);
    if (wrap) {
      wrap.querySelectorAll(".hw-audience-composition__chart, .hw-audience-composition__legend").forEach(function (el) {
        el.hidden = !hasData;
      });
    }
    canvas.hidden = !hasData;
    if (!hasData) {
      destroyChart("composition");
      return;
    }

    destroyChart("composition");
    charts.composition = new window.Chart(canvas, {
      type: "doughnut",
      data: {
        labels: segments.map(function (s) {
          return s.label;
        }),
        datasets: [
          {
            data: segments.map(function (s) {
              return Number(s.count || 0);
            }),
            backgroundColor: segments.map(function (s) {
              return AUDIENCE_COLORS.seg[s.key] || "#94a3b8";
            }),
            borderWidth: 0,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: "68%",
        plugins: { legend: { display: false } },
      },
    });
  }

  function renderDevice(payload) {
    var canvas = document.getElementById("hwAudienceDeviceChart");
    var list = document.getElementById("hwAudienceDeviceList");
    var shell = document.getElementById("hwAudienceDeviceShell");
    var chartShell = document.getElementById("hwAudienceDeviceChartShell");
    var empty = document.getElementById("hwAudienceDeviceEmpty");
    if (!canvas || !list) return;
    var device = payload.deviceBreakdown || {};
    var rows = Array.isArray(device.rows) ? device.rows : [];
    var total = rows.reduce(function (sum, row) { return sum + Number(row.count || 0); }, 0);
    var hasData = !!device.available && total > 0;
    canvas.hidden = !hasData;
    list.hidden = !hasData;
    if (shell) shell.hidden = hasData;
    if (chartShell) chartShell.hidden = hasData;
    toggleEmpty(empty, !hasData);
    if (!hasData) {
      destroyChart("device");
      list.innerHTML = "";
      return;
    }
    list.innerHTML = rows
      .map(function (row) {
        return "<li><span>" + row.label + "</span><strong>" + fmtNumber(row.count) + "</strong><em>" + Number(row.percent || 0).toFixed(1) + "%</em></li>";
      })
      .join("");
    destroyChart("device");
    charts.device = new window.Chart(canvas, {
      type: "doughnut",
      data: {
        labels: rows.map(function (r) { return r.label; }),
        datasets: [{
          data: rows.map(function (r) { return Number(r.count || 0); }),
          backgroundColor: ["#ff7a18", "#b85a1c", "#f6b44b", "#8d7358"],
          borderWidth: 0
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: "64%",
        plugins: { legend: { display: false } }
      }
    });
  }

  function renderSources(payload) {
    var canvas = document.getElementById("hwReaderSourcesChart");
    var empty = document.getElementById("hwReaderSourcesEmpty");
    var legend = document.getElementById("hwReaderSourcesLegend");
    var shell = document.getElementById("hwReaderSourcesShell");
    var chartShell = document.getElementById("hwReaderSourcesChartShell");
    if (!canvas) return;

    var rows = payload.readerSources || [];
    var hasData = payload.sourcesHasData && rows.length > 0;

    toggleEmpty(empty, !hasData);
    canvas.hidden = !hasData;
    if (legend) {
      legend.hidden = !hasData;
      if (hasData) {
        legend.innerHTML = rows
          .map(function (row) {
            var width = Math.max(8, Math.min(100, Number(row.percentage || 0)));
            return (
              "<li><span>" +
              row.label +
              "</span><strong>" +
              Number(row.percentage || 0).toFixed(1) +
              "%</strong><i style='width:" + width + "%'></i></li>"
            );
          })
          .join("");
      }
    }
    if (shell) shell.hidden = hasData;
    if (chartShell) chartShell.hidden = hasData;
    if (!hasData) {
      destroyChart("sources");
      return;
    }

    destroyChart("sources");
    charts.sources = new window.Chart(canvas, {
      type: "doughnut",
      data: {
        labels: rows.map(function (r) {
          return r.label;
        }),
        datasets: [
          {
            data: rows.map(function (r) {
              return Number(r.count || 0);
            }),
            backgroundColor: AUDIENCE_COLORS.donut,
            borderWidth: 0,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: "62%",
        plugins: { legend: { display: false } },
      },
    });
  }

  function renderHeatmap(payload) {
    var grid = document.getElementById("hwReaderActivityHeatmap");
    var empty = document.getElementById("hwReaderActivityHeatmapEmpty");
    var peakCard = document.getElementById("hwAudiencePeakCard");
    var peakLabel = document.querySelector("[data-hw-audience-peak-label]");
    var peakDay = document.querySelector("[data-hw-audience-peak-day]");
    if (!grid) return;

    var cells = payload.activityHeatmap || [];
    var max = Number(payload.activityHeatmapMax || 0);
    var hasData =
      (payload.flags && payload.flags.heatmap_has_data) || (max > 0 && cells.length > 0);

    toggleEmpty(empty, !hasData);
    if (peakCard) peakCard.hidden = false;
    if (peakLabel) peakLabel.textContent = (payload.activityHeatmapPeak && payload.activityHeatmapPeak.label) ? String(payload.activityHeatmapPeak.label) : "Awaiting data";
    if (peakDay) peakDay.textContent = (payload.activityHeatmapPeak && payload.activityHeatmapPeak.day) ? String(payload.activityHeatmapPeak.day) : "";
    if (payload.peakDebug) {
      console.debug("[HWAudience peak-debug]", payload.peakDebug);
    }
    if (!hasData) {
      Array.prototype.slice.call(grid.querySelectorAll(".hw-audience-heatmap__table")).forEach(function (node) {
        node.remove();
      });
      return;
    }

    var map = {};
    cells.forEach(function (c) {
      var mysqlDow = Number(c.day || 0);
      var displayDay = (mysqlDow + 6) % 7;
      var key = displayDay + ":" + Number(c.hour || 0);
      map[key] = Number(c.count || 0);
    });

    var days = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
    var table = document.createElement("div");
    table.className = "hw-audience-heatmap__table";
    var hours = document.createElement("div");
    hours.className = "hw-audience-heatmap__hours";
    var blank = document.createElement("span");
    blank.className = "hw-audience-heatmap__hour";
    blank.textContent = "";
    hours.appendChild(blank);
    for (var hr = 0; hr < 24; hr++) {
      var hourLabel = document.createElement("span");
      hourLabel.className = "hw-audience-heatmap__hour";
      hourLabel.textContent = (hr % 3 === 0) ? (String(hr).padStart(2, "0")) : "";
      hours.appendChild(hourLabel);
    }
    table.appendChild(hours);

    days.forEach(function (dayLabel, d) {
      var row = document.createElement("div");
      row.className = "hw-audience-heatmap__row";
      var label = document.createElement("span");
      label.className = "hw-audience-heatmap__day";
      label.textContent = dayLabel;
      row.appendChild(label);
      for (var hour = 0; hour < 24; hour++) {
        var cnt = map[d + ":" + hour] || 0;
        var cell = document.createElement("span");
        cell.className = "hw-audience-heatmap__cell";
        var alpha = max > 0 ? cnt / max : 0;
        cell.style.backgroundColor =
          "rgba(249, 115, 22, " + (0.08 + alpha * 0.88) + ")";
        cell.title = dayLabel + " " + hour + ":00 — " + cnt + " opens";
        row.appendChild(cell);
      }
      table.appendChild(row);
    });

    Array.prototype.slice.call(grid.querySelectorAll(".hw-audience-heatmap__table")).forEach(function (node) {
      node.remove();
    });
    grid.appendChild(table);
  }

  function renderGeo(payload) {
    var wrap = document.getElementById("hwAudienceGeoWrap");
    var map = document.getElementById("hwAudienceGeoMap");
    var list = document.getElementById("hwAudienceGeoList");
    var listShell = document.getElementById("hwAudienceGeoListShell");
    var empty = document.getElementById("hwAudienceGeoEmpty");
    if (!wrap || !map || !list) return;

    var geo = payload.geography || {};
    var rows = Array.isArray(geo.countries) ? geo.countries : [];
    var hasData = !!geo.available && rows.length > 0;
    var mapHost = map.querySelector(".hw-audience-geo__vector");
    if (!mapHost) {
      mapHost = document.createElement("div");
      mapHost.className = "hw-audience-geo__vector";
      map.insertBefore(mapHost, map.firstChild);
    }

    toggleEmpty(empty, !hasData);
    list.hidden = !hasData;
    if (listShell) listShell.hidden = hasData;
    map.classList.toggle("is-empty", !hasData);
    var data = {};
    rows.forEach(function (r) {
      var code = String(r.country_code || "").toUpperCase();
      if (!code) return;
      data[code] = Number(r.readers || 0);
    });

    if (window.jsVectorMap && (!charts.geo || !charts.geo.container || !charts.geo.container.closest("body"))) {
      mapHost.innerHTML = "";
      charts.geo = new window.jsVectorMap({
        selector: mapHost,
        map: "world",
        backgroundColor: "transparent",
        regionStyle: {
          initial: {
            fill: "rgba(82, 52, 32, 0.36)",
            stroke: "rgba(255,122,24,0.18)",
            strokeWidth: 0.8,
          },
          hover: {
            fill: "rgba(255,157,46,0.55)",
          },
          selected: {
            fill: "rgba(255,122,24,0.62)",
          },
        },
        series: {
          regions: [{
            values: data,
            scale: ["#4c2d1a", "#ff7a18", "#ffb44b"],
            normalizeFunction: "polynomial",
          }],
        },
        onRegionTooltipShow: function (event, tooltip, code) {
          var row = rows.find(function (r) { return String(r.country_code || "").toUpperCase() === String(code || "").toUpperCase(); });
          if (!row) {
            tooltip.text(tooltip.text() + ": No reader activity");
            return;
          }
          tooltip.text(row.country_name + ": " + fmtNumber(row.readers) + " readers (" + Number(row.share || 0).toFixed(1) + "%)");
        },
      });
    } else if (charts.geo && charts.geo.series && charts.geo.series.regions && charts.geo.series.regions[0]) {
      charts.geo.series.regions[0].setValues(data);
    }

    if (!hasData) {
      list.innerHTML = "";
      return;
    }

    list.innerHTML = rows
      .slice()
      .sort(function (a, b) {
        return Number(b.readers || 0) - Number(a.readers || 0);
      })
      .slice(0, 8)
      .map(function (r) {
        var width = Math.max(6, Math.min(100, Math.round(Number(r.share || 0))));
        return "<li><span>" + r.country_name + "</span><strong>" + fmtNumber(r.readers || 0) + "</strong><em>" + Number(r.share || 0).toFixed(1) + "%</em><i style='width:" + width + "%'></i></li>";
      })
      .join("");
  }

  function renderCommunity(payload) {
    var rows = payload.communityInteraction || [];
    if (!rows.length) return;
    var max = rows.reduce(function (m, r) {
      return Math.max(m, Number(r.count || 0));
    }, 0);
    rows.forEach(function (r) {
      var key = String(r.key || "");
      var countEl = document.querySelector("[data-hw-audience-community-count='" + key + "']");
      var deltaEl = document.querySelector("[data-hw-audience-community-delta='" + key + "']");
      var meterEl = document.querySelector("[data-hw-audience-community-meter='" + key + "']");
      if (countEl) countEl.textContent = fmtNumber(r.count || 0);
      if (deltaEl) {
        var changeVal = Number(r.change || 0);
        deltaEl.textContent = r.change_label || "Not tracked yet";
        deltaEl.classList.remove("is-up", "is-down", "is-flat");
        if (r.change == null || !isFinite(changeVal) || changeVal === 0) {
          deltaEl.classList.add("is-flat");
        } else if (changeVal > 0) {
          deltaEl.classList.add("is-up");
        } else {
          deltaEl.classList.add("is-down");
        }
      }
      if (meterEl) {
        var count = Number(r.count || 0);
        var w = max > 0 ? Math.round((count / max) * 100) : 0;
        if (!isFinite(w) || w < 0) w = 0;
        var degrees = Math.round((w / 100) * 360);
        var meterWrap = meterEl.parentElement;
        if (meterWrap) {
          meterWrap.style.background = "conic-gradient(rgba(255,122,24,0.82) " + degrees + "deg, rgba(255,122,24,0.16) " + degrees + "deg)";
          meterWrap.classList.toggle("is-empty", max <= 0 || count <= 0);
        }
      }
    });
  }

  function updateKpis(payload) {
    var map = {
      total_readers: "total_readers",
      followers: "followers",
      fans: "fans",
      favorites: "favorites",
      lists: "list_adds",
    };
    Object.keys(map).forEach(function (k) {
      var row = (payload.kpis || {})[map[k]] || {};
      var valueEl = document.querySelector("[data-hw-audience-kpi-value='" + k + "']");
      var deltaEl = document.querySelector("[data-hw-audience-kpi-delta='" + k + "']");
      if (valueEl) valueEl.textContent = fmtNumber(row.value || 0);
      if (deltaEl) {
        var dir = String(row.direction || "flat");
        var cls = dir === "up" ? "is-up" : (dir === "down" ? "is-down" : "is-flat");
        deltaEl.innerHTML = row.change_label ? '<span class="hw-audience-kpi__delta ' + cls + '">' + row.change_label + "</span>" : "";
      }
    });
  }

  function setControlsLoading(isLoading) {
    var root = document.querySelector("[data-hw-audience-analytics]");
    if (!root) return;
    root.classList.toggle("is-loading", !!isLoading);
    var range = root.querySelector("[data-hw-audience-range]");
    if (range) range.disabled = !!isLoading;
    var metric = root.querySelector("[data-hw-audience-growth-metric]");
    if (metric) metric.disabled = !!isLoading;
  }

  function fetchAudience(rangeValue, metricValue) {
    var payload = getPayload();
    if (!payload || !payload.api || !payload.storyId) return Promise.resolve();
    setControlsLoading(true);
    var url = new URL(payload.api.restUrl, window.location.origin);
    url.searchParams.set("story_id", String(payload.storyId));
    url.searchParams.set("range", String(rangeValue || payload.range.days || 30));
    if (metricValue) url.searchParams.set("metric", String(metricValue));
    var scrollY = window.scrollY || window.pageYOffset || 0;
    return fetch(url.toString(), {
      credentials: "same-origin",
      headers: {
        "X-WP-Nonce": String(payload.api.restNonce || ""),
      },
    })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        var next = json && json.data ? json.data : null;
        if (!next) throw new Error("Audience data request failed.");
        window.HWAudienceAnalytics = next;
        var period = document.querySelector("[data-hw-audience-period-label]");
        if (period && next.range && next.range.label) period.textContent = String(next.range.label);
        updateKpis(next);
        renderGrowth(next);
        renderNewReturning(next);
        renderComposition(next);
        renderSources(next);
        renderHeatmap(next);
        renderGeo(next);
        renderDevice(next);
        renderCommunity(next);
        try {
          var currentUrl = new URL(window.location.href);
          currentUrl.searchParams.set("hw_analytics_tab", "audience");
          currentUrl.searchParams.set("hw_range", String(next.range && next.range.days ? next.range.days : (rangeValue || 30)));
          window.history.replaceState({}, "", currentUrl.toString());
          window.scrollTo(0, scrollY);
        } catch (e) {}
      })
      .catch(function () {
        window.alert("Could not refresh audience analytics right now.");
      })
      .finally(function () {
        setControlsLoading(false);
      });
  }

  function initAudienceCharts() {
    var payload = getPayload();
    var root = document.querySelector("[data-hw-audience-analytics]");
    if (!payload || !root) {
      return;
    }

    renderGrowth(payload);
    renderNewReturning(payload);
    renderComposition(payload);
    renderSources(payload);
    renderHeatmap(payload);
    renderGeo(payload);
    renderDevice(payload);
    renderCommunity(payload);

    var metricSelect = document.getElementById("hwAudienceGrowthMetric");
    if (metricSelect) {
      metricSelect.addEventListener("change", function (event) {
        event.preventDefault();
        event.stopPropagation();
        renderGrowth(getPayload() || payload);
        var rangeControl = document.querySelector("[data-hw-audience-range]");
        fetchAudience(rangeControl ? rangeControl.value : (payload.range && payload.range.days ? payload.range.days : 30));
      });
    }
    var rangeSelect = document.querySelector("[data-hw-audience-range]");
    if (rangeSelect) {
      rangeSelect.addEventListener("change", function (event) {
        event.preventDefault();
        event.stopPropagation();
        fetchAudience(rangeSelect.value);
      });
    }
  }

  function boot() {
    if (!document.querySelector("[data-hw-audience-analytics]")) {
      return;
    }
    whenChartReady(initAudienceCharts);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
