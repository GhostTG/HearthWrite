import { Component, lazy, Suspense, useMemo, type ReactNode } from "react";
import type { Atlas3DCanvasProps } from "../../sections/story-manager/views/atlas/Atlas3DHud";
import { buildReader3DOverlays } from "../../sections/story-manager/views/atlas/atlas3dOverlays";
import type { Layers } from "../../sections/story-manager/views/atlas/presets";
import type { SketchShape } from "../../sections/story-manager/views/mapMarkers";
import type { ReaderAtlasMarker } from "./readerAtlasTypes";

const LazyAtlas3DCanvas = lazy(
  () => import("../../sections/story-manager/views/atlas/Atlas3DCanvas"),
);

class ReaderAtlas3DBoundary extends Component<
  { onFallback: () => void; children: ReactNode },
  { failed: boolean }
> {
  state = { failed: false };

  static getDerivedStateFromError() {
    return { failed: true };
  }

  render() {
    if (this.state.failed) {
      return (
        <div className="hw-ra-3d-fallback">
          <p>3D view is unavailable on this device.</p>
          <button type="button" className="hw-ra-zoom-fit" onClick={this.props.onFallback}>
            Return to 2D
          </button>
        </div>
      );
    }
    return this.props.children;
  }
}

export function ReaderAtlas3DHost({
  canvasProps,
  visibleMarkers,
  sketches,
  layers,
  selectedMarkerId,
  onReturn2D,
}: {
  canvasProps: Omit<Atlas3DCanvasProps, "pins" | "routes" | "regions" | "labels"> &
    Partial<Pick<Atlas3DCanvasProps, "pins" | "routes" | "regions" | "labels">>;
  visibleMarkers?: readonly ReaderAtlasMarker[];
  sketches?: readonly SketchShape[];
  layers?: Layers;
  selectedMarkerId?: number | null;
  onReturn2D: () => void;
}) {
  const overlays = useMemo(() => {
    if (visibleMarkers && layers) {
      return buildReader3DOverlays(visibleMarkers, sketches ?? [], layers, selectedMarkerId ?? null);
    }
    return {
      pins: canvasProps.pins ?? [],
      routes: canvasProps.routes,
      regions: canvasProps.regions,
      labels: canvasProps.labels,
    };
  }, [
    visibleMarkers,
    sketches,
    layers,
    selectedMarkerId,
    canvasProps.pins,
    canvasProps.routes,
    canvasProps.regions,
    canvasProps.labels,
  ]);

  return (
    <div className="hw-ra-3d-host">
      <ReaderAtlas3DBoundary onFallback={onReturn2D}>
        <Suspense fallback={<div className="hw-ra-skeleton" />}>
          <LazyAtlas3DCanvas
            {...canvasProps}
            pins={overlays.pins}
            routes={overlays.routes}
            regions={overlays.regions}
            labels={overlays.labels}
            onReturn2D={onReturn2D}
          />
        </Suspense>
      </ReaderAtlas3DBoundary>
    </div>
  );
}
