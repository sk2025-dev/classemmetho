import ResponsableFamilleSondageShow from "../../ResponsableFamille/Sondage/Show";
import { withBasePath } from "../../../Utils/urlHelper";

export default function PublicSondageShow(props) {
    const publicToken = props?.publicToken;

    return (
        <ResponsableFamilleSondageShow
            {...props}
            backHref={withBasePath("", "/")}
            headerTitle="Repondre au sondage"
            headerSubtitle="Vous etes connecte. Votre participation est liee a votre compte."
            badgeLabel="Lien public"
            submitUrl={
                publicToken
                    ? withBasePath(
                          "",
                          `/sondages/public/${publicToken}/reponses`,
                      )
                    : null
            }
        />
    );
}
