import { Component, lazy, Suspense, type ReactNode } from "react";
import type { Atlas3DCanvasProps } from "../../sections/story-manager/views/atlas/Atlas3DHud";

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
  onReturn2D,
}: {
  canvasProps: Atlas3DCanvasProps;
  onReturn2D: () => void;
}) {
  return (
    <div className="hw-ra-3d-host">
      <ReaderAtlas3DBoundary onFallback={onReturn2D}>
        <Suspense fallback={<div className="hw-ra-skeleton" />}>
          <LazyAtlas3DCanvas {...canvasProps} onReturn2D={onReturn2D} />
        </Suspense>
      </ReaderAtlas3DBoundary>
    </div>
  );
}
