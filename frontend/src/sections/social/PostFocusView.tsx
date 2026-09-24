import { SocialPost } from "../../components/SocialPost";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { WpSocialBootCommon } from "../../islands/communities/bootstrap";
import { Text } from "../../primitives/Text";
import type { CommunityDTO, PostCommentDTO, PostDTO } from "../../types/social";
import "./post-focus.css";

type PostFocusViewProps = {
  boot: WpSocialBootCommon;
  post: PostDTO | null;
  loading?: boolean;
  error?: string;
  navActive: "activity" | "communities";
  myCommunities?: CommunityDTO[];
  backLabel: string;
  onBack: () => void;
  onOpenCommunity?: (community: CommunityDTO) => void;
  currentUserId?: number;
  loggedIn?: boolean;
  busyId?: number | null;
  onVote?: (post: PostDTO, vote: 1 | -1) => void;
  onVoteComment?: (post: PostDTO, comment: PostCommentDTO, vote: 1 | -1) => void;
  onReply?: (post: PostDTO, body: string, parentId?: number) => void;
  onDelete?: (post: PostDTO, mode: "delete" | "archive") => void;
  onDeleteComment?: (post: PostDTO, comment: PostCommentDTO) => void;
};

export function PostFocusView({
  boot,
  post,
  loading,
  error,
  navActive,
  myCommunities = [],
  backLabel,
  onBack,
  onOpenCommunity,
  currentUserId,
  loggedIn,
  busyId,
  onVote,
  onVoteComment,
  onReply,
  onDelete,
  onDeleteComment,
}: PostFocusViewProps) {
  return (
    <div className="hw-communities-app__shell hw-post-focus" data-hw-section="social.post">
      <SocialSideNav
        boot={boot}
        active={navActive}
        myCommunities={myCommunities}
        activeCommunitySlug={post?.community?.slug}
        onOpenCommunity={onOpenCommunity}
      />
      <div className="hw-post-focus__main">
        <button type="button" className="hw-post-focus__back" onClick={onBack}>
          {backLabel}
        </button>
        {loading ? <p className="hw-post-focus__status">Loading post…</p> : null}
        {error ? <p className="hw-post-focus__status">{error}</p> : null}
        {post ? (
          <>
            {post.community ? (
              <Text variant="meta" as="p" className="hw-post-focus__context">
                In{" "}
                <a href={post.community.url}>{post.community.name}</a>
              </Text>
            ) : null}
            <SocialPost
              post={post}
              showReason={false}
              collapseThread={false}
              className="hw-social-post--focus"
              currentUserId={currentUserId}
              onVote={loggedIn ? onVote : undefined}
              onVoteComment={loggedIn ? onVoteComment : undefined}
              onReply={loggedIn ? onReply : undefined}
              onDelete={onDelete}
              onDeleteComment={onDeleteComment}
              voting={busyId === post.id}
              commenting={busyId === post.id}
            />
          </>
        ) : null}
      </div>
    </div>
  );
}
