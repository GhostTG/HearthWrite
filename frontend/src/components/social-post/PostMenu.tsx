type PostMenuProps = {
  open: boolean;
  setOpen: (next: boolean | ((v: boolean) => boolean)) => void;
  askDelete: (mode: "delete" | "archive") => void;
};

export function PostMenu({ open: menuOpen, setOpen: setMenuOpen, askDelete }: PostMenuProps) {
  return (
    <div className="hw-social-post__menu">
      <button
        type="button"
        className="hw-social-post__menu-btn"
        aria-haspopup="menu"
        aria-expanded={menuOpen}
        aria-label="Post actions"
        onClick={() => setMenuOpen((v) => !v)}
      >
        <span aria-hidden="true">⋯</span>
      </button>
      {menuOpen ? (
        <div className="hw-social-post__menu-list" role="menu">
          <button
            type="button"
            role="menuitem"
            className="hw-social-post__menu-item"
            onPointerDown={(e) => {
              e.preventDefault();
              e.stopPropagation();
              setMenuOpen(false);
              askDelete("archive");
            }}
          >
            Archive
          </button>
          <button
            type="button"
            role="menuitem"
            className="hw-social-post__menu-item hw-social-post__menu-item--danger"
            onPointerDown={(e) => {
              e.preventDefault();
              e.stopPropagation();
              setMenuOpen(false);
              askDelete("delete");
            }}
          >
            Delete
          </button>
        </div>
      ) : null}
    </div>
  );
}
